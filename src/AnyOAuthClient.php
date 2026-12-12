<?php

declare(strict_types=1);

namespace Drupal\anyoauth_login;

use Drupal\Core\Config\ConfigFactoryInterface;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;

/**
 * AnyOAuth HTTP client.
 */
class AnyOAuthClient {

  public function __construct(
    private readonly ClientInterface $httpClient,
    private readonly ConfigFactoryInterface $configFactory,
  ) {}

  /**
   * Current plugin settings.
   */
  public function settings(): array {
    $config = $this->configFactory->get('anyoauth_login.settings');

    return [
      'client_id' => (string) $config->get('client_id'),
      'client_secret' => (string) $config->get('client_secret'),
      'provider' => (string) ($config->get('provider') ?: 'google'),
      'api_base' => rtrim((string) ($config->get('api_base') ?: 'https://api.anyoauth.com'), '/'),
      'default_role' => (string) ($config->get('default_role') ?: 'authenticated'),
      'button_label' => (string) ($config->get('button_label') ?: 'Continue with AnyOAuth'),
    ];
  }

  /**
   * Whether credentials are present.
   */
  public function isConfigured(): bool {
    $settings = $this->settings();

    return $settings['client_id'] !== '' && $settings['client_secret'] !== '';
  }

  /**
   * Build the authorization URL.
   */
  public function authorizeUrl(string $provider, string $state, string $challenge, string $redirect): string {
    $settings = $this->settings();

    return $settings['api_base'] . '/authorize?' . http_build_query([
      'client_id' => $settings['client_id'],
      'provider' => $provider,
      'redirect_uri' => $redirect,
      'response_type' => 'code',
      'state' => $state,
      'code_challenge' => $challenge,
      'code_challenge_method' => 'S256',
    ], '', '&', PHP_QUERY_RFC3986);
  }

  /**
   * Exchange a code for a profile token.
   */
  public function exchangeCode(string $code, string $verifier, string $redirect): array|\Throwable {
    $settings = $this->settings();

    try {
      $response = $this->httpClient->post($settings['api_base'] . '/v1/token', [
        'form_params' => [
          'grant_type' => 'authorization_code',
          'client_id' => $settings['client_id'],
          'client_secret' => $settings['client_secret'],
          'code' => $code,
          'redirect_uri' => $redirect,
          'code_verifier' => $verifier,
        ],
        'headers' => ['Accept' => 'application/json'],
        'timeout' => 15,
      ]);
    }
    catch (GuzzleException $e) {
      return $e;
    }

    return $this->decode($response->getStatusCode(), (string) $response->getBody());
  }

  /**
   * Read the verified profile.
   */
  public function profile(string $accessToken): array|\Throwable {
    $settings = $this->settings();

    try {
      $response = $this->httpClient->get($settings['api_base'] . '/v1/profile', [
        'headers' => [
          'Accept' => 'application/json',
          'Authorization' => 'Bearer ' . $accessToken,
        ],
        'timeout' => 15,
      ]);
    }
    catch (GuzzleException $e) {
      return $e;
    }

    $profile = $this->decode($response->getStatusCode(), (string) $response->getBody());
    if (is_array($profile) && (!isset($profile['subject']) || !is_string($profile['subject']) || $profile['subject'] === '')) {
      return new \RuntimeException('AnyOAuth returned an invalid profile.');
    }

    return $profile;
  }

  /**
   * Decode a response.
   */
  private function decode(int $status, string $body): array|\Throwable {
    if ($status < 200 || $status >= 300) {
      return new \RuntimeException('AnyOAuth returned HTTP ' . $status . '.');
    }

    $data = json_decode($body, TRUE);
    if (!is_array($data)) {
      return new \RuntimeException('AnyOAuth returned an invalid response.');
    }

    return $data;
  }

  /**
   * Base64url-encoded SHA-256 PKCE challenge.
   */
  public static function codeChallenge(string $verifier): string {
    return rtrim(strtr(base64_encode(hash('sha256', $verifier, TRUE)), '+/', '-_'), '=');
  }

  /**
   * Random base64url token.
   */
  public static function randomToken(int $bytes = 32): string {
    return rtrim(strtr(base64_encode(random_bytes($bytes)), '+/', '-_'), '=');
  }

}
