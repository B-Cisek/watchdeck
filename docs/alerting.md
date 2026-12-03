# Reguły powiadomień (alerting)

Kiedy Watchdeck wysyła powiadomienie i dokąd. Powiadomienia wysyłają **reguły**: trigger z
parametrami, a do tego lista kanałów z ustawień (email, Discord). Sama zmiana statusu checka nie
wysyła niczego.

Kod jest w `src/Alerting/`, a sama wysyłka na kanały w `src/Notification/`.

## Model

`AlertRule` (tabela `alert_rules`, kanały w `alert_rule_channels`):

| Pole | Znaczenie |
|------|-----------|
| `service` | serwis reguły; ustalony przy tworzeniu (`POST /api/services/{id}/alert-rules`), nie zmienia się |
| `trigger` | `TriggerType`, od niego zależy `config` i `scope` |
| `config` | JSONB, kształt zależy od triggera (klasy w `src/Alerting/Config/`) |
| `check` | dla scope `check`: pilnowany check |
| `logSource` | dla scope `container`: pilnowany kontener; **null = wszystkie kontenery serwisu** |
| `channels` | kanały, na które idzie alert (co najmniej jeden) |
| `cooldownSeconds` | po alercie przez tyle sekund reguła milczy |
| `enabled` | wyłączona reguła zostaje w bazie, ale nic nie wysyła |
| `lastFiredAt`, `windowStartedAt`, `windowHits` | stan: cooldown i liczenie wystąpień w oknie |

`scope` (`check` / `container`) wynika z triggera (`TriggerType::scope()`), więc nie ma osobnej
kolumny. Encja pilnuje, żeby reguła wskazywała to, czego wymaga jej trigger, i to z jej serwisu.
API waliduje to samo wcześniej (`#[ValidAlertRule]`) i zwraca błąd 422 pod konkretnym polem.

Usunięcie checka, LogSource lub serwisu usuwa jego reguły. Usunięcie kanału zdejmuje go z reguł,
a reguły zostają.

Zmiana triggera, configu albo tego, czego reguła pilnuje, zeruje jej stan (cooldown i licznik).
Zmiana kanałów, cooldownu albo `enabled` stanu nie rusza.

## Triggery

| Trigger | Scope | Config (domyślnie) | Wysyła, gdy |
|---------|-------|--------------------|-------------|
| `check_failed` | check | `failures` (3) | porażka i `consecutiveFailures == failures`: **jeden alert na serię** porażek |
| `check_recovered` | check | `afterFailures` (1) | sukces po co najmniej `afterFailures` porażkach z rzędu |
| `log_contains` | container | `text`, `caseSensitive` (false), `occurrences` (1), `windowSeconds` | linia zawiera tekst |
| `log_regex` | container | `pattern` (PCRE z ogranicznikami, np. `/error \d+/i`), `occurrences` (1), `windowSeconds` | linia pasuje do wzorca |

Triggery logowe wysyłają alert po `occurrences` pasujących liniach w ciągu `windowSeconds`. Przy
`occurrences > 1` okno jest wymagane.

### Nowy trigger

1. Case w `TriggerType` (z `scope()` i `configClass()`).
2. Klasa configu: readonly DTO z `#[Assert\...]`. Trigger logowy implementuje `CountsOccurrences`
   i używa traitu `RequiresWindowForOccurrences`.
3. Evaluator z `#[AsTaggedItem(TriggerType::X->value)]`:
   - check: `CheckTriggerEvaluator::evaluate()` zwraca `NotificationMessage` albo null,
   - log: `LogTriggerEvaluator::matches()` + `describe()`; licznik, okno i cooldown są wspólne.
4. Testy `test_every_check_trigger_has_an_evaluator` / `test_every_log_trigger_has_an_evaluator`
   przypominają o evaluatorze. Na froncie: typ w `src/types/alertRule.ts`, pole w szkicu i
   walidacja w `src/utils/alertRules.ts`, wiersz w `ServicesAlertRules.vue`.

## Przebieg: checki

```
CheckExecutor
  └─ CheckExecuted { success, consecutiveFailures, previousConsecutiveFailures, error }  ──► [async]

[async]  CheckExecuted → EvaluateCheckRules
           ├─ findEnabledForCheck(checkId)        (z checkiem, serwisem i kanałami)
           ├─ reguła w cooldownie?          → pomiń
           ├─ config nie do odczytania?     → log error, pomiń (inne reguły dalej)
           └─ evaluator → NotificationMessage?
                └─ AlertSender: lastFiredAt = now, SendToChannel per kanał  ──► [async]
```

Reguły checków nie mają własnego licznika, bo oba liczniki niesie event. Nie trzeba też locka: worker
`async` obsługuje jedną wiadomość naraz, a reguła checka zapisuje tylko `lastFiredAt`.

## Przebieg: logi

```
LogIngestor (po commicie batcha)
  └─ LogLinesIngested { logSourceId, serviceId, lineIds }  ──► [async]
       lineIds to tylko linie wstawione teraz: batch wysłany przez Vector ponownie nie daje eventu.

[async]  LogLinesIngested → EvaluateLogRules
           ├─ findEnabledForLogSourceLocked(source, service)   SELECT … FOR UPDATE
           │     reguły kontenera + reguły "wszystkie kontenery" serwisu
           ├─ brak reguł?                   → koniec (linie nie są wczytywane)
           ├─ linie batcha po loggedAt, id
           └─ dla każdej reguły (pomijając te w cooldownie):
                po liniach: matches()? → hit(loggedAt, occurrences, windowSeconds)
                próg osiągnięty → AlertSender, koniec tej reguły w tym batchu
```

- **Okno** jest stałe i liczy się od pierwszego trafienia, według czasu zalogowania linii, a nie
  czasu przyjścia batcha. Trafienia z kilku batchy się sumują. Trafienie po końcu okna zaczyna nowe.
- **Jeden alert na batch** na regułę: 500 linii `ERROR` naraz to jeden alert.
- **W cooldownie reguła niczego nie liczy**, więc kolejny alert wymaga nowych wystąpień.
- **Lock wierszy** (`PESSIMISTIC_WRITE`) trwa do commita transakcji `event.bus`. Dwa batche tego
  samego źródła nie nadpisują sobie licznika. Zapytanie jest bez joinów, bo PostgreSQL nie
  blokuje strony nullable w outer join.
- **Regex**, który w trakcie dopasowania wyczerpie limit (`pcre.backtrack_limit`, JIT), liczy się
  jako brak dopasowania i jest logowany raz na batch.

## Wysyłka

`AlertSender` wysyła jeden `SendToChannel` na każdy kanał reguły (async command, transport
`async`). `SendToChannelHandler` pomija wyłączony lub usunięty kanał i robi retry tylko dla
kanału, który się wysypał (3 próby). Zły config kanału trafia od razu do `failed`.

Treść jest po polsku:

| Trigger | Temat | Treść |
|---------|-------|-------|
| `check_failed` | `shop / Homepage nie działa` | liczba porażek, czas, ostatni błąd |
| `check_recovered` | `shop / Homepage znów działa` | czas, liczba porażek przed sukcesem |
| logowe | `shop / shop-app: log zawiera „ERROR”` / `… pasuje do /x/i` | linia (do 500 znaków); przy progu > 1 liczba wystąpień, okno i jego początek |

## API

| Metoda | Ścieżka | Uwagi |
|--------|---------|-------|
| GET | `/api/alert-rules?checkId=…` / `?serviceId=…` | bez filtra wszystkie; od najstarszej |
| POST | `/api/services/{id}/alert-rules` | 201 |
| PUT | `/api/alert-rules/{id}` | zastępuje całą regułę |
| DELETE | `/api/alert-rules/{id}` | 204 |

Body: `trigger`, `channelIds`, `config` (pominięty = domyślne), `checkId`, `logSourceId`,
`cooldownSeconds` (0), `enabled` (true). Odpowiedź dodaje `id`, `serviceId`, `scope` i
`lastFiredAt`.

## Frontend (watchdeck-vue)

- Modal checka (`ServicesCheckModal.vue`) ma sekcję **Notifications**: reguły `check_failed` i
  `check_recovered` tego checka. Zapis: najpierw check, potem reguły. Jeśli check się zapisze, a
  któraś reguła nie, modal zostaje otwarty z błędami przy regułach, a kolejny zapis aktualizuje już
  zapisany check.
- W sekcji **Logs** strony serwisu przycisk **Alerts** otwiera `ServicesLogAlertsModal.vue` z
  regułami logów serwisu: jednego kontenera albo wszystkich.
- `syncRules()` (`src/utils/alertRules.ts`) usuwa reguły, których nie ma już w formularzu,
  tworzy nowe i aktualizuje tylko zmienione. Błąd jednej reguły nie zatrzymuje pozostałych.

## Pliki

| Plik | Rola |
|------|------|
| `src/Alerting/Entity/AlertRule.php` | reguła, jej stan, `hit()`, `isCoolingDown()`, `fired()` |
| `src/Alerting/Enum/TriggerType.php` | triggery, ich scope i klasy configu |
| `src/Alerting/Config/*` | configi triggerów, `AlertRuleConfigFactory` |
| `src/Alerting/Validator/*` | `ValidAlertRule`, `ValidRegex` |
| `src/Alerting/Command/*` | Create / Update / Delete + `AlertRuleSubjects` |
| `src/Alerting/Controller/AlertRuleController.php` | API |
| `src/Alerting/Evaluator/*` | evaluatory triggerów |
| `src/Alerting/EventListener/EvaluateCheckRules.php` | odbiorca `CheckExecuted` |
| `src/Alerting/EventListener/EvaluateLogRules.php` | odbiorca `LogLinesIngested` |
| `src/Alerting/AlertSender.php` | `fired()` + `SendToChannel` per kanał |
| `src/Logs/Event/LogLinesIngested.php` | event wysyłany przez `LogIngestor` |

Testy: `tests/Alerting/` (encja, configi, zapis, API, ewaluacja checków i logów) oraz
`tests/Logs/Controller/IngestLogsControllerTest.php` (`LogLinesIngested`).
