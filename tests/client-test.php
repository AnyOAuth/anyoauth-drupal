<?php
/**
 * Dependency-free checks for the Drupal AnyOAuth client helpers.
 */

require_once __DIR__ . '/../src/AnyOAuthClient.php';

use Drupal\anyoauth_login\AnyOAuthClient;

$failures = [];

function check(bool $condition, string $message): void
{
    global $failures;

    if (!$condition) {
        $failures[] = $message;
    }
}

$verifier  = 'dBjftJeZ4CVP-mB92K27uhbUJU1p1r_wW1gFWFOEjXk';
$challenge = AnyOAuthClient::codeChallenge($verifier);
check('E9Melhoa2OwvFrEMTJguCHaoeK1t8URWbuGJSstw-cM' === $challenge, 'RFC 7636 challenge');

$token = AnyOAuthClient::randomToken(32);
check(43 === strlen($token), 'random token length');
check($token !== AnyOAuthClient::randomToken(32), 'random token uniqueness');

if ($failures) {
    fwrite(STDERR, "FAIL\n" . implode("\n", $failures) . "\n");
    exit(1);
}

echo "PASS AnyOAuth Drupal client helpers\n";
