<?php

declare(strict_types=1);

use App\Support\ProductionSafety;
use Illuminate\Config\Repository;
use Psr\Log\AbstractLogger;

function spyLogger(): AbstractLogger
{
    return new class extends AbstractLogger
    {
        /** @var list<string> */
        public array $critical = [];

        public function log($level, string|Stringable $message, array $context = []): void
        {
            if ($level === 'critical') {
                $this->critical[] = (string) $message;
            }
        }
    };
}

const SHOPPER_SECRET_SET = ['services' => ['storefront' => ['shopper_ip_secret' => 'a-shared-secret-of-at-least-32-characters']]];

it('forces APP_DEBUG off in production and logs it', function (): void {
    $config = new Repository(['app' => ['debug' => true], 'auth' => ['two_factor' => ['enforce' => true]], ...SHOPPER_SECRET_SET]);
    $log = spyLogger();

    ProductionSafety::enforce(true, $config, $log);

    expect($config->get('app.debug'))->toBeFalse()
        ->and($log->critical)->toHaveCount(1);
});

it('leaves debug alone outside production, and is silent when it is already off', function (): void {
    $local = new Repository(['app' => ['debug' => true], 'auth' => ['two_factor' => ['enforce' => true]], ...SHOPPER_SECRET_SET]);
    ProductionSafety::enforce(false, $local, $log = spyLogger());
    expect($local->get('app.debug'))->toBeTrue()->and($log->critical)->toBe([]);

    $off = new Repository(['app' => ['debug' => false], 'auth' => ['two_factor' => ['enforce' => true]], ...SHOPPER_SECRET_SET]);
    ProductionSafety::enforce(true, $off, $log = spyLogger());
    expect($off->get('app.debug'))->toBeFalse()->and($log->critical)->toBe([]);
});

it('forces staff two-factor on in production, whatever the env says, and logs it', function (): void {
    $config = new Repository(['app' => ['debug' => false], 'auth' => ['two_factor' => ['enforce' => false]], ...SHOPPER_SECRET_SET]);
    ProductionSafety::enforce(true, $config, $log = spyLogger());

    expect($config->get('auth.two_factor.enforce'))->toBeTrue()
        ->and($config->get('auth.two_factor.enforce_forced_on'))->toBeTrue()
        ->and($log->critical)->toHaveCount(1);

    $local = new Repository(['auth' => ['two_factor' => ['enforce' => false]]]);
    ProductionSafety::enforce(false, $local, spyLogger());
    expect($local->get('auth.two_factor.enforce'))->toBeFalse();
});

// Audit S-4: the shopper-IP signing secret is required in production (loud, not fatal).
it('shouts when the shopper-IP secret is missing or short in production only', function (): void {
    $missing = new Repository(['app' => ['debug' => false], 'auth' => ['two_factor' => ['enforce' => true]]]);
    ProductionSafety::enforce(true, $missing, $log = spyLogger());
    expect($log->critical)->toHaveCount(1)->and($log->critical[0])->toContain('STOREFRONT_SHOPPER_IP_SECRET');

    $short = new Repository(['app' => ['debug' => false], 'auth' => ['two_factor' => ['enforce' => true]], 'services' => ['storefront' => ['shopper_ip_secret' => 'zq9x']]]);
    ProductionSafety::enforce(true, $short, $log = spyLogger());
    expect($log->critical)->toHaveCount(1)->and($log->critical[0])->not->toContain('zq9x');

    ProductionSafety::enforce(false, $missing, $log = spyLogger());
    expect($log->critical)->toBe([]);
});
