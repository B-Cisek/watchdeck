<?php

declare(strict_types=1);

namespace App\Tests\Authentication\Controller;

use App\Authentication\Entity\User;
use App\Tests\ApiTestCase;
use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactoryInterface;
use Symfony\Component\Uid\Uuid;

/**
 * @internal
 *
 * @coversNothing
 */
final class MeControllerTest extends ApiTestCase
{
    private const string PASSWORD = 'correct-horse';

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        // Login throttling outlives a test run, so no two tests may share an IP.
        $this->client->setServerParameter('REMOTE_ADDR', implode('.', [10, random_int(0, 255), random_int(0, 255), random_int(1, 254)]));

        $this->user = $this->createUser($this->uniqueEmail());
        $this->client->loginUser($this->user);
    }

    public function test_change_password_requires_authentication(): void
    {
        $this->client->restart();
        $this->client->disableReboot();

        $this->client->jsonRequest('PUT', '/api/me/password', ['currentPassword' => self::PASSWORD, 'newPassword' => 'new-password']);

        self::assertResponseStatusCodeSame(401);
    }

    public function test_change_password_lets_user_log_in_with_new_password_only(): void
    {
        $this->client->jsonRequest('PUT', '/api/me/password', ['currentPassword' => self::PASSWORD, 'newPassword' => 'new-password']);

        self::assertResponseStatusCodeSame(204);

        $this->client->jsonRequest('POST', '/api/login', ['email' => $this->user->getEmail(), 'password' => self::PASSWORD]);
        self::assertResponseStatusCodeSame(401);

        $this->client->jsonRequest('POST', '/api/login', ['email' => $this->user->getEmail(), 'password' => 'new-password']);
        self::assertResponseIsSuccessful();
    }

    public function test_change_password_keeps_current_session(): void
    {
        $this->client->jsonRequest('PUT', '/api/me/password', ['currentPassword' => self::PASSWORD, 'newPassword' => 'new-password']);
        self::assertResponseStatusCodeSame(204);

        $this->client->request('GET', '/api/me');

        self::assertResponseIsSuccessful();
    }

    public function test_change_password_rejects_wrong_current_password(): void
    {
        $this->client->jsonRequest('PUT', '/api/me/password', ['currentPassword' => 'wrong', 'newPassword' => 'new-password']);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(['Current password is invalid.'], $this->json()['errors']['currentPassword']);
    }

    public function test_change_password_rejects_too_short_password(): void
    {
        $this->client->jsonRequest('PUT', '/api/me/password', ['currentPassword' => self::PASSWORD, 'newPassword' => 'abc']);

        self::assertResponseStatusCodeSame(422);
        self::assertArrayHasKey('plainPassword', $this->json()['errors']);
    }

    public function test_change_email_returns_user_with_new_email(): void
    {
        $email = $this->uniqueEmail();

        $this->client->jsonRequest('PUT', '/api/me/email', ['currentPassword' => self::PASSWORD, 'email' => strtoupper($email)]);

        self::assertResponseIsSuccessful();
        self::assertSame($email, $this->json()['email']);
    }

    public function test_change_email_keeps_current_session(): void
    {
        $email = $this->uniqueEmail();
        $this->client->jsonRequest('PUT', '/api/me/email', ['currentPassword' => self::PASSWORD, 'email' => $email]);
        self::assertResponseIsSuccessful();

        $this->client->request('GET', '/api/me');

        self::assertResponseIsSuccessful();
        self::assertSame($email, $this->json()['email']);
    }

    public function test_change_email_rejects_wrong_current_password(): void
    {
        $this->client->jsonRequest('PUT', '/api/me/email', ['currentPassword' => 'wrong', 'email' => $this->uniqueEmail()]);

        self::assertResponseStatusCodeSame(422);
        self::assertArrayHasKey('currentPassword', $this->json()['errors']);
    }

    public function test_change_email_rejects_invalid_email(): void
    {
        $this->client->jsonRequest('PUT', '/api/me/email', ['currentPassword' => self::PASSWORD, 'email' => 'not-an-email']);

        self::assertResponseStatusCodeSame(422);
        self::assertArrayHasKey('email', $this->json()['errors']);
    }

    public function test_change_email_rejects_email_of_another_user(): void
    {
        $other = $this->createUser($this->uniqueEmail());

        $this->client->jsonRequest('PUT', '/api/me/email', ['currentPassword' => self::PASSWORD, 'email' => $other->getEmail()]);

        self::assertResponseStatusCodeSame(409);
    }

    public function test_change_email_to_current_email_is_not_a_conflict(): void
    {
        $this->client->jsonRequest('PUT', '/api/me/email', ['currentPassword' => self::PASSWORD, 'email' => $this->user->getEmail()]);

        self::assertResponseIsSuccessful();
    }

    private function createUser(string $email): User
    {
        $hash = self::getContainer()->get(PasswordHasherFactoryInterface::class)->getPasswordHasher(User::class)->hash(self::PASSWORD);
        $user = new User(Uuid::v7(), $email, $hash);
        $this->persist($user);

        return $user;
    }

    private function uniqueEmail(): string
    {
        return Uuid::v7()->toRfc4122().'@example.com';
    }
}
