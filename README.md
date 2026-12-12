# AnyOAuth Login for Drupal

A Drupal 10/11 module for Google, GitHub and passwordless email through AnyOAuth. It provides a
settings form, login and callback routes, a block, and a user base field that stores the
project-scoped AnyOAuth subject.

The module is built and tested in `integrations/kits/drupal`. Drupal.org project hosting and the
security advisory process are human gates.

## Install for development

Copy the module to `modules/custom/anyoauth_login` (or use a Composer path repository), then enable
it:

```sh
drush en anyoauth_login
drush cr
```

When adding the module to an existing site, run database updates so the user base field is installed:

```sh
drush updb
```

## Configure

1. Create a project at `https://app.anyoauth.com`.
2. Visit `/admin/config/people/anyoauth`.
3. Register this exact callback in the AnyOAuth project:

```
https://example.com/anyoauth/callback
```

4. Paste the client ID and secret, choose the provider and new-user role, and save.

Place the **AnyOAuth login** block in a region, or link to:

```
/anyoauth/login/google
/anyoauth/login/github
/anyoauth/login/email
```

## Security model

- Every login creates a private temp-store transaction with state and a PKCE S256 verifier.
- The callback validates the state with `hash_equals`, consumes it once and exchanges the code.
- The profile token is used only for `/v1/profile` and is not stored.
- Existing users are found by the `anyoauth_subject` base field, never by email.
- If the email belongs to an existing user, sign-in fails instead of linking accounts.
- New users get the configured low-privilege role.

## Test

```sh
php -l anyoauth_login.module
php -l src/AnyOAuthClient.php
php -l src/Controller/AnyOAuthController.php
php -l src/Form/SettingsForm.php
php -l src/Plugin/Block/AnyOAuthLoginBlock.php
php tests/client-test.php
```

The dependency-free test covers the RFC 7636 challenge and random token generation. A full
integration test needs a Drupal site with a configured AnyOAuth project.

## Release checklist

- [ ] Enable the module on a Drupal 10/11 staging site and run database updates.
- [ ] Test the settings form, block, callback, new-user role and existing-user match.
- [ ] Create a Drupal.org project and submit the module for review (human gate).
- [ ] Tag `v0.1.0` and attach the module archive to the GitHub release.
