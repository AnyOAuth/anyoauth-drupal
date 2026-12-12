<?php

declare(strict_types=1);

namespace Drupal\anyoauth_login\Controller;

use Drupal\anyoauth_login\AnyOAuthClient;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\TempStore\PrivateTempStoreFactory;
use Drupal\Core\Url;
use Drupal\user\Entity\Role;
use Drupal\user\UserInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * Starts and completes the AnyOAuth login.
 */
class AnyOAuthController extends ControllerBase {

  public function __construct(
    private readonly AnyOAuthClient $client,
    private readonly PrivateTempStoreFactory $tempStoreFactory,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('anyoauth_login.client'),
      $container->get('tempstore.private'),
    );
  }

  /**
   * Start a login.
   */
  public function login(Request $request, string $provider): RedirectResponse {
    if (!$this->client->isConfigured()) {
      $this->messenger()->addError($this->t('AnyOAuth is not configured. Add the client ID and secret in the AnyOAuth Login settings.'));
      return $this->front();
    }

    $settings = $this->client->settings();
    $state = AnyOAuthClient::randomToken(24);
    $verifier = AnyOAuthClient::randomToken(64);

    $this->tempStoreFactory
      ->get('anyoauth_login')
      ->set('pending', [
        'state' => $state,
        'verifier' => $verifier,
        'provider' => $provider,
      ]);

    return new RedirectResponse(
      $this->client->authorizeUrl(
        $provider,
        $state,
        AnyOAuthClient::codeChallenge($verifier),
        $this->callbackUrl(),
      )
    );
  }

  /**
   * Complete a login.
   */
  public function callback(Request $request): RedirectResponse {
    $store = $this->tempStoreFactory->get('anyoauth_login');
    $pending = $store->get('pending');
    $store->delete('pending');

    $state = $request->query->get('state');
    $code = $request->query->get('code');

    if (!is_array($pending) || !isset($pending['state'], $pending['verifier']) || !is_string($state) || !is_string($code) || $code === '' || !hash_equals((string) $pending['state'], $state)) {
      return $this->fail('The AnyOAuth sign-in session is invalid or expired. Start again.');
    }

    $token = $this->client->exchangeCode($code, (string) $pending['verifier'], $this->callbackUrl());
    if ($token instanceof \Throwable || empty($token['access_token'])) {
      $this->logger('anyoauth_login')->error('Token exchange failed: @message', ['@message' => $token instanceof \Throwable ? $token->getMessage() : 'missing access_token']);
      return $this->fail('AnyOAuth could not complete the sign-in.');
    }

    $profile = $this->client->profile((string) $token['access_token']);
    if ($profile instanceof \Throwable || empty($profile['subject'])) {
      $this->logger('anyoauth_login')->error('Profile request failed: @message', ['@message' => $profile instanceof \Throwable ? $profile->getMessage() : 'missing subject']);
      return $this->fail('AnyOAuth could not read your profile.');
    }

    $user = $this->findOrCreateUser($profile);
    if (!$user) {
      return $this->fail('An account with this email already exists. Sign in with your existing method.');
    }

    user_login_finalize($user);
    $this->logger('anyoauth_login')->notice('AnyOAuth login for user @uid.', ['@uid' => $user->id()]);

    return $this->front();
  }

  /**
   * Exact callback URL for the AnyOAuth project.
   */
  public function callbackUrl(): string {
    return Url::fromRoute('anyoauth_login.callback', [], ['absolute' => TRUE])->toString();
  }

  /**
   * Find by subject, or create without linking by email.
   */
  private function findOrCreateUser(array $profile): ?UserInterface {
    $storage = $this->entityTypeManager()->getStorage('user');
    $subject = (string) $profile['subject'];

    $ids = $storage->getQuery()
      ->accessCheck(FALSE)
      ->condition('anyoauth_subject', $subject)
      ->range(0, 1)
      ->execute();

    if ($ids !== []) {
      return $storage->load(reset($ids)) ?: NULL;
    }

    $email = isset($profile['email']) && is_string($profile['email']) ? $profile['email'] : '';
    if ($email !== '' && $storage->loadByProperties(['mail' => $email])) {
      return NULL;
    }

    $base = trim((string) ($profile['username'] ?? $profile['name'] ?? 'anyoauth'));
    $base = preg_replace('/[^\p{L}\p{N}_.-]+/u', '-', $base) ?: 'anyoauth';
    $username = $base;
    $suffix = 1;
    while ($storage->loadByProperties(['name' => $username])) {
      $username = $base . '-' . $suffix++;
    }

    $settings = $this->client->settings();
    $role = Role::load($settings['default_role']) ? $settings['default_role'] : 'authenticated';

    $user = $storage->create([
      'name' => $username,
      'mail' => $email,
      'status' => 1,
      'roles' => [$role],
      'anyoauth_subject' => $subject,
      'pass' => \Drupal::service('password_generator')->generate(32),
    ]);
    $user->save();

    return $user;
  }

  /**
   * Redirect to the front page with an error.
   */
  private function fail(string $message): RedirectResponse {
    $this->messenger()->addError($message);
    return $this->front();
  }

  /**
   * Front-page redirect.
   */
  private function front(): RedirectResponse {
    return new RedirectResponse(Url::fromRoute('<front>', [], ['absolute' => TRUE])->toString());
  }

}
