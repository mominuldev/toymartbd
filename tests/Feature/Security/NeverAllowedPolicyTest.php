<?php

declare(strict_types=1);

use App\Models\Enums\Role;
use App\Models\User;
use App\Policies\Attributes\NeverAllowed;
use App\Policies\Policy;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Gate;

/*
 * Invariant policies hold for the owner too (audit S-6).
 *
 * super_admin passes every gate through Gate::before — except a policy method marked
 * #[NeverAllowed], which says "nobody, ever" (immutable versions, insert-only history, sign-in
 * code hashes). These tests keep that honest: an unmarked `return false;` method fails, and every
 * marked one is asserted to deny super_admin.
 */

/** @return list<array{policy: class-string, method: string, marked: bool, alwaysFalse: bool}> */
function policyMethods(): array
{
    $found = [];
    foreach (glob(app_path('Policies/*Policy.php')) ?: [] as $file) {
        $class = 'App\\Policies\\'.basename($file, '.php');
        if (! is_subclass_of($class, Policy::class)) {
            continue;
        }
        $lines = file($file) ?: [];
        foreach ((new ReflectionClass($class))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            if ($method->getDeclaringClass()->getName() !== $class) {
                continue;
            }
            $body = implode('', array_slice($lines, (int) $method->getStartLine() - 1, (int) $method->getEndLine() - (int) $method->getStartLine() + 1));
            $inner = trim((string) preg_replace('/^.*?\{(.*)\}\s*$/s', '$1', $body));
            $found[] = [
                'policy' => $class,
                'method' => $method->getName(),
                'marked' => $method->getAttributes(NeverAllowed::class) !== [],
                'alwaysFalse' => $inner === 'return false;',
            ];
        }
    }

    return $found;
}

it('marks every policy method that only returns false as NeverAllowed', function (): void {
    $unmarked = array_values(array_map(
        static fn (array $m): string => $m['policy'].'::'.$m['method'],
        array_filter(policyMethods(), static fn (array $m): bool => $m['alwaysFalse'] && ! $m['marked']),
    ));

    expect($unmarked)->toBe([], 'Add #[NeverAllowed] (an invariant) or check a Permission (a rule a role can be given).');
});

it('denies super_admin every NeverAllowed ability', function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    $owner = User::factory()->withRole(Role::SuperAdmin)->create()->refresh();
    $models = array_flip(array_reverse(Gate::policies(), true)); // policy => a model it covers

    $marked = array_values(array_filter(policyMethods(), static fn (array $m): bool => $m['marked']));
    expect($marked)->not->toBeEmpty();

    foreach ($marked as $m) {
        $model = $models[$m['policy']] ?? null;
        expect($model)->not->toBeNull("{$m['policy']} is registered for no model");

        // The class name is enough: Gate resolves the policy from it, and these methods need no record.
        $allowed = (new ReflectionMethod($m['policy'], $m['method']))->getNumberOfParameters() > 1
            ? Gate::forUser($owner)->allows($m['method'], [(new ReflectionClass((string) $model))->newInstanceWithoutConstructor()])
            : Gate::forUser($owner)->allows($m['method'], [$model]);

        expect($allowed)->toBeFalse("super_admin passed {$m['policy']}::{$m['method']}");
    }
});

it('still lets super_admin through every other ability', function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    $owner = User::factory()->withRole(Role::SuperAdmin)->create()->refresh();
    $models = array_flip(array_reverse(Gate::policies(), true));

    expect(Gate::forUser($owner)->allows('update', [$models[App\Policies\SeoPolicy::class]]))->toBeTrue()
        ->and(Gate::forUser($owner)->allows('create', [$models[App\Policies\CmsLayoutVersionPolicy::class]]))->toBeTrue()
        ->and(Gate::forUser($owner)->allows('orders.view'))->toBeTrue();
});
