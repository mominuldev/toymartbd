<?php

declare(strict_types=1);

namespace App\Domain\Payment\Gateways\Sslcommerz;

use SensitiveParameter;

/**
 * The IPN / return-POST signature, reimplemented from SSLCommerz's own PHP library
 * (`lib/SslCommerzNotification.php`, SSLCOMMERZ_hash_verify; research §1.2):
 *
 *   1. split the posted `verify_key` on "," — the field names the signature covers;
 *   2. take those fields' posted values;
 *   3. add `store_passwd` => md5(store password);
 *   4. ksort; 5. join as key=value with "&"; 6. md5 and compare to `verify_sign`.
 *
 * `verify_sign_sha2` also appears in sample payloads, but its construction is
 * undocumented ([UNVERIFIED] in the research), so it is never relied on.
 *
 * Runs on the raw posted strings, before anything is parsed into a domain object or
 * written (rule 19). Comparison is constant-time.
 *
 * The posted `verify_key` itself chooses what is signed, so a valid signature over a short
 * list would leave every other field unauthenticated. A notification is refused unless the
 * list covers {@see REQUIRED} — the fields the handler reads (audit FU-P7). The re-query
 * already protects the money; this is defence in depth.
 */
final class SslcommerzSignature
{
    /** Fields every accepted notification must have signed: the handler acts on these. */
    public const array REQUIRED = ['amount', 'status', 'tran_id', 'val_id'];

    /** @param  array<string, mixed>  $post */
    public static function verify(array $post, #[SensitiveParameter] string $storePassword): bool
    {
        $sign = $post['verify_sign'] ?? null;
        $keys = $post['verify_key'] ?? null;
        if (! is_string($sign) || ! is_string($keys) || $sign === '' || trim($keys) === '') {
            return false;
        }
        $signed = array_map(trim(...), explode(',', $keys));
        if (array_diff(self::REQUIRED, $signed) !== []) {
            return false;
        }

        return hash_equals(self::sign($post, $keys, $storePassword), strtolower($sign));
    }

    /**
     * The signature for these posted fields. Public so hand-authored test fixtures can be
     * signed exactly the way the library verifies them.
     *
     * @param  array<string, mixed>  $post
     */
    public static function sign(array $post, string $verifyKey, #[SensitiveParameter] string $storePassword): string
    {
        $data = [];
        foreach (explode(',', $verifyKey) as $field) {
            $field = trim($field);
            if ($field === '') {
                continue;
            }
            $value = $post[$field] ?? '';
            $data[$field] = is_scalar($value) ? (string) $value : '';
        }
        $data['store_passwd'] = md5($storePassword);
        ksort($data);

        $pairs = [];
        foreach ($data as $key => $value) {
            $pairs[] = $key.'='.$value;
        }

        return md5(implode('&', $pairs));
    }
}
