<?php

declare(strict_types=1);

namespace App\Policies\Attributes;

use Attribute;
use Illuminate\Support\Facades\Gate;
use ReflectionMethod;

/**
 * Marks a policy method that encodes an invariant — "nobody, ever" (an immutable version, an
 * insert-only history, sign-in code hashes) — rather than a permission (audit S-6).
 *
 * super_admin passes every other check through Gate::before (AuthServiceProvider). For a method
 * carrying this attribute Gate::before abstains instead, so the policy's `false` holds for the
 * owner too, including a hijacked owner session. tests/Feature/Security/NeverAllowedPolicyTest.php
 * fails on a policy method that only returns `false` without it.
 */
#[Attribute(Attribute::TARGET_METHOD)]
final class NeverAllowed
{
    /** @var array<string, bool> "Policy::method" => carries the attribute */
    private static array $memo = [];

    /**
     * Whether the policy that would answer `$ability` for `$arguments` marks it NeverAllowed.
     *
     * @param  array<int, mixed>  $arguments
     */
    public static function covers(string $ability, array $arguments): bool
    {
        $target = $arguments[0] ?? null;
        if (! is_object($target) && ! (is_string($target) && class_exists($target))) {
            return false;
        }

        $policy = Gate::getPolicyFor($target);
        if ($policy === null || ! method_exists($policy, $ability)) {
            return false;
        }

        $key = $policy::class.'::'.$ability;

        return self::$memo[$key] ??= (new ReflectionMethod($policy, $ability))->getAttributes(self::class) !== [];
    }
}
