# Przebieg checków

Jak Watchdeck uruchamia checki: co, kiedy i na którą kolejkę trafia oraz kto to obsługuje.

Zasada: **scheduler tylko wybiera i kolejkuje checki, workery je wykonują.** Każdy check to
osobna wiadomość `RunCheck` na transporcie `checks`, więc N workerów wykonuje N checków naraz.
Jeden wolny check nie blokuje reszty.

## Procesy

| Proces | Komenda | Co robi | Dev (`.symfony.local.yaml`) | Prod (`.deploy/docker-compose.yml`) |
|--------|---------|---------|-----------------------------|-------------------------------------|
| scheduler + eventy | `messenger:consume scheduler_default async` | co 10 s kolejkuje due checki, obsługuje eventy i powiadomienia | worker `messenger` | serwis `worker`, dokładnie 1 |
| workery checków | `messenger:consume checks` | wykonują checki | worker `checks`, 1 proces | serwis `worker-checks`, `CHECKS_WORKERS` replik (domyślnie 2) |

- W dev oba workery startują razem z `symfony serve` i restartują się po zmianach w `config/` i `src/`.
  `compose.yaml` zawiera tylko infrastrukturę (Postgres, Redis, Mercure, Mailpit).
- Scheduler (`scheduler_default`) musi działać w **jednym** procesie, bo drugi tykałby podwójnie.
  Na prod pilnuje tego `container_name`. Workerów `checks` może być dowolnie wiele: w `.env`
  na serwerze ustawiasz `CHECKS_WORKERS`, a liczba replik to liczba checków wykonywanych naraz.
- Repliki `worker-checks` współdzielą lock przez `LOCK_DSN` (na prod Postgres advisory locks),
  więc lock per check działa między kontenerami.

## Kolejki (transporty)

Wszystkie są w `config/packages/messenger.yaml`. Każdy transport to osobny Redis stream.

| Transport | Co na nim ląduje | Kto wrzuca | Retry |
|-----------|------------------|------------|-------|
| `scheduler_default` | `RunCommandMessage('app:checks:run')` co 10 s | Scheduler (`#[AsPeriodicTask]`) | — |
| `checks` | `RunCheck` (jedna wiadomość = jeden check) | `ChecksRunCommand` | **0**: padnięty cel to wynik, nie błąd |
| `async` | `CheckExecuted`, `CheckStatusChanged`, `SendToChannel` | `CheckExecutor`, `AlertSender` | 3x, backoff 1 s × 2 |
| `failed` | wiadomości z `async`, którym skończyły się retry | Messenger | — |

## Przebieg krok po kroku

```
[scheduler_default]  co 10 s
  RunCommandMessage('app:checks:run')                    → default.bus
    └─ ChecksRunCommand                                  (worker: scheduler_default)
         ├─ lock "checks-run"  (zajęty → koniec)
         ├─ findDue(now)
         ├─ check->claim(now) dla każdego  → nextCheckAt = now + interval
         ├─ flush()
         └─ RunCheck(checkId, scheduledAt=now) dla każdego   ──► [checks]

[checks]
  RunCheck                                               → default.bus
    └─ RunCheckHandler                                   (worker: checks, N sztuk)
         ├─ check usunięty / wyłączony?        → pomiń
         ├─ scheduledAt starszy niż interwał?  → pomiń (zator, w drodze jest nowszy)
         ├─ lock "check-{id}" zajęty?          → pomiń
         └─ CheckExecutor::execute()
              ├─ runner (http / tcp) → CheckOutcome
              ├─ check->record()    → status, licznik błędów, nextCheckAt
              ├─ persist CheckResult + flush()
              ├─ log (kanał "checks")
              ├─ CheckExecuted                              ──► [async]
              └─ CheckStatusChanged (gdy status się zmienił)  ──► [async]

[async]
  CheckExecuted        → EvaluateCheckRules (reguły powiadomień checka)
                           └─ reguła spełniona → AlertSender
                                └─ SendToChannel per kanał reguły  ──► [async]
                                     └─ SendToChannelHandler → NotificationDispatcher → email / discord
  CheckStatusChanged   → (brak handlera)
```

```mermaid
sequenceDiagram
    participant S as scheduler_default
    participant C as ChecksRunCommand
    participant DB as Postgres
    participant QC as checks (Redis)
    participant H as RunCheckHandler (worker ×N)
    participant E as CheckExecutor
    participant QA as async (Redis)

    S->>C: RunCommandMessage('app:checks:run')
    C->>C: lock 'checks-run'
    C->>DB: findDue(now)
    C->>DB: claim() + flush (nextCheckAt = now + interval)
    C->>QC: RunCheck × liczba due checków
    C->>C: release lock

    QC->>H: RunCheck
    H->>DB: find(checkId)
    H->>H: enabled? świeży? lock 'check-{id}'?
    H->>E: execute(check)
    E->>E: runner->run() → CheckOutcome
    E->>DB: record() + persist(CheckResult) + flush
    E->>QA: CheckExecuted
    opt status się zmienił
        E->>QA: CheckStatusChanged
    end
```

## 1. Tyknięcie: Scheduler → `ChecksRunCommand`

`src/Monitoring/Console/ChecksRunCommand.php`, `#[AsPeriodicTask(frequency: '10 seconds')]`.

- Harmonogram (`src/Schedule.php`) jest `stateful` i `processOnlyLastMissedRun(true)`:
  po przestoju workera nadrabiane jest tylko jedno, ostatnie tyknięcie.
- `RunCommandMessage` nie ma nazwy busa, więc trafia na `default.bus`. Ten bus nie ma
  `doctrine_transaction`, ma za to `doctrine_ping_connection` i `doctrine_close_connection`.
- Komenda **niczego nie wykonuje**. Zajmuje lock, wybiera due checki, zaklepuje je i kolejkuje.
  Całość trwa milisekundy, więc tyknięcia nie przepadają.

### Lock `checks-run`

Gwarantuje, że checki wybiera i zaklepuje tylko jeden run naraz. Bez niego dwa runy mogłyby
zakolejkować ten sam check. `acquire()` jest nieblokujące: zajęty lock oznacza koniec tyknięcia.
Store locków ustawia `LOCK_DSN`. W dev to `flock`: pliki na jednej maszynie, co wystarcza, bo
wszystkie procesy działają na hoście. Na prod to `postgresql+advisory`, wspólny dla wszystkich
kontenerów, więc lock per check w handlerze działa też między replikami `worker-checks`.

### Wybór: `findDue(now)`

```sql
WHERE enabled = true AND next_check_at <= :now ORDER BY next_check_at ASC
```

Zapytanie korzysta z indeksu `(enabled, next_check_at)`. Najdłużej czekające checki trafiają
na kolejkę jako pierwsze.

### Zaklepanie: `Check::claim(now)`

```php
$check->claim($now);   // nextCheckAt = now + interval
// ... flush(), dopiero potem dispatch
```

- Bez tego następne tyknięcie (za 10 s) wybrałoby check ponownie, jeśli jego `RunCheck`
  jeszcze czeka w kolejce.
- Kolejność **flush → dispatch** jest celowa. Jeśli wysyłka się nie uda (Redis leży), check jest
  zaklepany, ale nie wykonany. Po upływie interwału znów stanie się due i zostanie zakolejkowany.
  Utracona wiadomość kosztuje jeden interwał, nie więcej. Błąd wysyłki jest logowany
  (`Check could not be queued`), a pozostałe checki są kolejkowane dalej.
- `claim()` nie rusza statusu ani `lastCheckedAt`. Rzeczywisty `nextCheckAt` ustawi `record()`
  po wykonaniu.

### Wiadomość: `RunCheck`

`src/Monitoring/Message/RunCheck.php`: `checkId` + `scheduledAt`. Nie zawiera encji ani configu,
bo handler wczytuje świeży stan z bazy.

**`RunCheck` celowo nie implementuje `App\Shared\Bus\Async\Command`.** Messenger
(`SendersLocator`) wysyła wiadomość na *wszystkie* transporty przypisane do jej klasy i do jej
interfejsów. Z tym interfejsem trafiłaby jednocześnie na `checks` i na `async`. Routing jest
więc po samej klasie:

```yaml
routing:
    App\Monitoring\Message\RunCheck: checks
```

Pilnuje tego test `ScheduledChecksRunTest::test_a_tick_queues_checks_on_the_checks_transport_only`.

## 2. Wykonanie: `RunCheckHandler`

`src/Monitoring/MessageHandler/RunCheckHandler.php`, `#[AsMessageHandler(bus: 'default.bus')]`.

Handler jest na `default.bus`, a nie na `command.async.bus`, bo tamten ma `doctrine_transaction`.
Transakcja trzymałaby się przez całe żądanie HTTP, czyli do `timeoutSeconds`.

Zanim wykona check, sprawdza po kolei:

| Warunek | Po co |
|---------|-------|
| check nie istnieje lub `enabled = false` | usunięty albo wstrzymany, gdy wiadomość czekała |
| `scheduledAt < now - interval` | wiadomość przeleżała w zatorze dłużej niż interwał, a scheduler zakolejkował już nowszą |
| lock `check-{id}` zajęty | ten sam check wykonuje się na innym workerze. Dwa naraz ścigałyby się o `status` i `consecutiveFailures`, a powiadomienie mogłoby pójść dwa razy |

Potem wywołuje `CheckExecutor::execute()`. **Wyjątki są łapane i logowane**
(`Check could not be executed`), a nie rzucane dalej. Retry albo replay z `failed` uruchomiłby
nieaktualny check, a następny run i tak przyjdzie z kolejnym interwałem. To samo robi
`max_retries: 0` na transporcie, jako druga linia obrony.

Worker po każdej wiadomości resetuje serwisy, w tym EntityManagera. Błąd `flush()` w jednym
checku nie psuje więc następnych.

## 3. `CheckExecutor`: runner, zapis, eventy

`src/Monitoring/CheckExecutor.php`:

1. Zapamiętuje poprzedni status.
2. Wybiera runner z lokatora po `$check->getType()->value` (`#[AsTaggedItem('http'|'tcp')]`).
3. `runner->run()` zwraca `CheckOutcome { success, durationMs, error, details }`.
4. `Check::record()` aktualizuje stan i ustawia `nextCheckAt = checkedAt + interval`.
5. `persist(CheckResult)` + `flush()`: wiersz historii (`check_results`) i stan checka w jednym zapisie.
6. Log w kanale `checks` (w dev: `var/log/checks.log`).
7. Eventy na `async`, wysyłane od razu po flushu.

### Runnery

- **HTTP** (`HttpCheckRunner`): `url`, `method` (`GET`/`HEAD`), `expectedStatus`. `timeout` i
  `max_duration` = `timeoutSeconds`, `max_redirects: 0`, `User-Agent: WatchDeck-Monitor/1.0`,
  bez pobierania body. Sukces: status == `expectedStatus`. Błąd transportu daje porażkę
  z komunikatem wyjątku.
- **TCP** (`TcpCheckRunner`): `host`, `port`, `fsockopen()` z timeoutem. Udane połączenie = sukces.

Oba najpierw budują config przez `CheckConfigFactory`. Niepoprawny config rzuca wyjątek
**przed** `record()`, więc nie powstaje wynik, a status się nie zmienia.

### Maszyna stanów (`Check::record()`)

- sukces: `consecutiveFailures = 0`, `status = UP`,
- porażka: `++consecutiveFailures`; od 2 z rzędu (`FAILURES_TO_DOWN`) `status = DOWN`.

```
            sukces                     sukces
PENDING ───────────────► UP ◄──────────────────── DOWN
   │                      │                        ▲
   │ 2 porażki z rzędu    │ 2 porażki z rzędu      │
   └──────────────────────┴────────────────────────┘
```

### `nextCheckAt`: kto i kiedy go ustawia

| Moment | Wartość |
|--------|---------|
| nowy check | `createdAt`, czyli od razu |
| zakolejkowanie (`claim()`) | `now + interval` |
| po wykonaniu (`record()`) | `checkedAt + interval` |
| `update()` ze zmianą typu lub configu | teraz (i reset do `PENDING`) |
| `update()` ze zmianą tylko interwału | `lastCheckedAt + nowy interwał` |
| `setEnabled(true)` dla wyłączonego checka | teraz |

## 4. Eventy i kto je obsługuje

Oba eventy implementują `App\Shared\Bus\Async\Event`, więc idą przez `event.bus` na transport
`async` (`allow_no_handlers: true`).

| Event | Kiedy | Handler |
|-------|-------|---------|
| `CheckExecuted` | po każdym wykonaniu | `EvaluateCheckRules` |
| `CheckStatusChanged` | gdy status się zmienił, np. pierwszy sukces `PENDING → UP` | brak |

Powiadomienia wysyłają **reguły** (`src/Alerting/`, szczegóły w [alerting.md](alerting.md)), a nie sama zmiana statusu. `EvaluateCheckRules`
bierze włączone reguły checka (`AlertRule` ze scope `check`). Pomija te w cooldownie, a resztę
sprawdza evaluatorem swojego triggera:

| Trigger | Wysyła, gdy | Config |
|---------|-------------|--------|
| `check_failed` | porażka i `consecutiveFailures == failures`: jeden alert na serię porażek | `failures` (domyślnie 3) |
| `check_recovered` | sukces i `previousConsecutiveFailures >= afterFailures` | `afterFailures` (domyślnie 1) |

Oba liczniki niesie `CheckExecuted`, więc reguły checków nie mają własnego licznika.
`AlertSender` ustawia regule `lastFiredAt` (cooldown) i wysyła `SendToChannel` (async command,
transport `async`) dla każdego jej kanału. `SendToChannelHandler` zbuduje config kanału i przez
`NotificationDispatcher` wybierze sender (`email` / `discord`). Wyłączony kanał pomija. Jedna komenda obsługuje jeden
kanał, więc retry dotyczy tylko kanału, który się wysypał. Zły config kanału daje
`UnrecoverableMessageHandlingException` i wiadomość idzie od razu do `failed`.

Checki i powiadomienia mają osobne transporty. Lawina checków nie opóźnia więc powiadomień,
a zator w powiadomieniach nie blokuje checków.

## 5. Co się dzieje, gdy…

| Sytuacja | Efekt |
|----------|-------|
| cel nie odpowiada / zły status | normalna porażka: `CheckResult` z `success=false`, licznik +1 |
| niepoprawny `config` w bazie | wyjątek łapany w handlerze i logowany. Brak wyniku, status bez zmian. Check jest kolejkowany co interwał (nie co 10 s, bo `claim()` przesuwa termin) |
| poprzedni run schedulera wciąż trwa | tyknięcie kończy się od razu (lock `checks-run`) |
| Redis niedostępny przy kolejkowaniu | check zaklepany, ale nie zakolejkowany. Wróci po interwale |
| żaden worker `checks` nie działa | wiadomości się kumulują. Po starcie workera stare są odrzucane (starsze niż interwał), a wykonywane są tylko świeże |
| zator: ten sam check zakolejkowany dwa razy | starsza wiadomość odrzucona jako nieaktualna albo pominięta przez lock `check-{id}` |
| check usunięty lub wstrzymany w trakcie czekania | handler go pomija |
| błąd `flush()` w executorze | log, a worker resetuje EntityManagera przed kolejną wiadomością |
| błąd wysyłki eventu na `async` | wynik jest już zapisany, event (i powiadomienie) przepada, log |

## 6. Precyzja i ograniczenia

- Checki są wybierane co 10 s, więc rzeczywisty odstęp to interwał plus do ~10 s, plus czas
  oczekiwania w kolejce.
- Następny termin liczony jest od `checkedAt`, czyli od końca wykonania, więc czas trwania
  checka też się dokłada.
- Zakolejkowany check jest „niewidoczny” dla schedulera przez jeden interwał. Wykonanie, które
  trwa dłużej niż interwał, jest wyłapywane przez lock per check.

## Pliki

| Plik | Rola |
|------|------|
| `src/Schedule.php` | domyślny harmonogram (stateful) |
| `src/Monitoring/Console/ChecksRunCommand.php` | periodic task: lock, `findDue`, `claim`, kolejkowanie `RunCheck` |
| `src/Monitoring/Message/RunCheck.php` | wiadomość: jeden check do wykonania |
| `src/Monitoring/MessageHandler/RunCheckHandler.php` | worker: sprawdzenia, lock per check, wywołanie executora |
| `src/Monitoring/CheckExecutor.php` | runner → record → zapis → log → eventy |
| `src/Monitoring/Runner/*` | `HttpCheckRunner`, `TcpCheckRunner`, `CheckOutcome` |
| `src/Monitoring/Entity/Check.php` | stan, `claim()`, `record()`, `nextCheckAt` |
| `src/Monitoring/Entity/CheckResult.php` | historia wyników |
| `src/Monitoring/Event/*` | `CheckExecuted`, `CheckStatusChanged` |
| `src/Alerting/EventListener/EvaluateCheckRules.php` | odbiorca `CheckExecuted`: reguły powiadomień checka |
| `config/packages/messenger.yaml` | busy, transporty (`checks`, `async`, `failed`), routing |

Testy: `tests/Monitoring/Console/ChecksRunCommandTest.php` (kolejkowanie),
`tests/Monitoring/MessageHandler/RunCheckHandlerTest.php` (wykonanie),
`tests/Monitoring/Console/ScheduledChecksRunTest.php` (scheduler → `checks` → `async`),
`tests/Monitoring/Entity/CheckTest.php` (`claim()`).
