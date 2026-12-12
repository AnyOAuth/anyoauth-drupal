<?php

declare(strict_types=1);

namespace Drupal\anyoauth_login\Form;

use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\user\Entity\Role;

/**
 * AnyOAuth Login settings.
 */
class SettingsForm extends ConfigFormBase {

  /**
   * {@inheritdoc}
   */
  protected function getEditableConfigNames(): array {
    return ['anyoauth_login.settings'];
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'anyoauth_login_settings';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $config = $this->config('anyoauth_login.settings');

    $form['callback'] = [
      '#type' => 'item',
      '#title' => $this->t('Callback URL'),
      '#markup' => '<code>' . Url::fromRoute('anyoauth_login.callback', [], ['absolute' => TRUE])->toString() . '</code>',
      '#description' => $this->t('Register this exact URL in the AnyOAuth project.'),
    ];

    $form['client_id'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Client ID'),
      '#default_value' => $config->get('client_id'),
      '#required' => TRUE,
      '#size' => 60,
    ];

    $form['client_secret'] = [
      '#type' => 'password',
      '#title' => $this->t('Client secret'),
      '#description' => $this->t('Leave blank to keep the saved secret.'),
      '#size' => 60,
      '#attributes' => ['autocomplete' => 'off'],
    ];

    $form['provider'] = [
      '#type' => 'select',
      '#title' => $this->t('Default provider'),
      '#default_value' => $config->get('provider') ?: 'google',
      '#options' => [
        'google' => $this->t('Google'),
        'github' => $this->t('GitHub'),
        'email' => $this->t('Passwordless email'),
      ],
    ];

    $roles = [];
    foreach (Role::loadMultiple() as $id => $role) {
      if ($id !== 'anonymous') {
        $roles[$id] = $role->label();
      }
    }

    $form['default_role'] = [
      '#type' => 'select',
      '#title' => $this->t('New user role'),
      '#default_value' => $config->get('default_role') ?: 'authenticated',
      '#options' => $roles,
      '#description' => $this->t('Choose a low-privilege role for accounts created by AnyOAuth.'),
    ];

    $form['button_label'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Button label'),
      '#default_value' => $config->get('button_label') ?: 'Continue with AnyOAuth',
      '#size' => 60,
    ];

    $form['api_base'] = [
      '#type' => 'url',
      '#title' => $this->t('API origin'),
      '#default_value' => $config->get('api_base') ?: 'https://api.anyoauth.com',
      '#description' => $this->t('Override only for local development or a test deployment.'),
    ];

    return parent::buildForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    parent::validateForm($form, $form_state);

    $base = (string) $form_state->getValue('api_base');
    if (!filter_var($base, FILTER_VALIDATE_URL)) {
      $form_state->setErrorByName('api_base', $this->t('Enter a valid API origin.'));
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $config = $this->config('anyoauth_login.settings');
    $secret = (string) $form_state->getValue('client_secret');

    $config
      ->set('client_id', (string) $form_state->getValue('client_id'))
      ->set('client_secret', $secret !== '' ? $secret : $config->get('client_secret'))
      ->set('provider', (string) $form_state->getValue('provider'))
      ->set('default_role', (string) $form_state->getValue('default_role'))
      ->set('button_label', (string) $form_state->getValue('button_label'))
      ->set('api_base', rtrim((string) $form_state->getValue('api_base'), '/'))
      ->save();

    parent::submitForm($form, $form_state);
  }

}
