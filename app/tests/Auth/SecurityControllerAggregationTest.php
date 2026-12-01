<?php

declare(strict_types=1);

namespace Tests\Auth;

use App\Auth\Contract\AuthenticatorInterface;
use App\Auth\SecurityController;

final class SecurityControllerAggregationTest extends AuthTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->writeStandardDefaults();
    }

    public function testOneSupportingAuthenticatorSucceeds(): void
    {
        $security = $this->security([
            $this->authenticator(true, 'ed'),
        ]);

        self::assertSame('ed', $security->authenticate(['anything' => true]));
    }

    public function testAFailingSupportedAuthenticatorAbortsEvenIfAnotherWouldSucceed(): void
    {
        $security = $this->security([
            $this->authenticator(true, null),
            $this->authenticator(true, 'ed'),
        ]);

        self::assertNull($security->authenticate(['anything' => true]), 'a presented credential failed: fail closed');
    }

    public function testConflictingAccountsFail(): void
    {
        $security = $this->security([
            $this->authenticator(true, 'ed'),
            $this->authenticator(true, 'admin'),
        ]);

        self::assertNull($security->authenticate(['anything' => true]));
    }

    public function testTheSameAccountFromSeveralAuthenticatorsSucceeds(): void
    {
        $security = $this->security([
            $this->authenticator(true, 'ed'),
            $this->authenticator(true, 'ed'),
        ]);

        self::assertSame('ed', $security->authenticate(['anything' => true]));
    }

    public function testNoSupportingAuthenticatorFails(): void
    {
        $security = $this->security([
            $this->authenticator(false, 'ed'),
        ]);

        self::assertNull($security->authenticate(['anything' => true]));
    }

    /** @param list<AuthenticatorInterface> $authenticators */
    private function security(array $authenticators): SecurityController
    {
        $security = new SecurityController(
            $this->accountProvider(),
            $authenticators,
            $this->authorizer(),
            true,
        );
        $security->init();

        return $security;
    }

    private function authenticator(bool $supports, ?string $account): AuthenticatorInterface
    {
        return new class ($supports, $account) implements AuthenticatorInterface {
            public function __construct(private readonly bool $supported, private readonly ?string $account)
            {
            }

            public function init(): void
            {
            }

            public function supports(array $request): bool
            {
                return $this->supported;
            }

            public function authenticate(array $request): ?string
            {
                return $this->account;
            }
        };
    }
}
