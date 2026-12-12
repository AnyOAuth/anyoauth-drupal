<?php

declare(strict_types=1);

namespace Drupal\anyoauth_login\Plugin\Block;

use Drupal\Core\Block\BlockBase;
use Drupal\Core\Url;

/**
 * Provides an AnyOAuth login button.
 *
 * @Block(
 *   id = "anyoauth_login",
 *   admin_label = @Translation("AnyOAuth login")
 * )
 */
class AnyOAuthLoginBlock extends BlockBase {

  /**
   * {@inheritdoc}
   */
  public function build(): array {
    $config = \Drupal::config('anyoauth_login.settings');
    $provider = (string) ($config->get('provider') ?: 'google');
    $label = (string) ($config->get('button_label') ?: 'Continue with AnyOAuth');

    return [
      '#type' => 'link',
      '#title' => $label,
      '#url' => Url::fromRoute('anyoauth_login.login', ['provider' => $provider]),
      '#attributes' => ['class' => ['button', 'button--primary', 'anyoauth-login-button']],
      '#cache' => [
        'contexts' => ['config:anyoauth_login.settings'],
      ],
    ];
  }

}
