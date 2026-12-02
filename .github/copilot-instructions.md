## Local Development and Integration Testing

This plugin is developed in a standalone repository and symlinked into a Local by WP Engine WordPress installation.

### Environment Configuration

The repository uses `direnv` to inherit the Local site's environment, including its PHP and MySQL configuration.

-   `.envrc.example` documents the required environment configuration.
-   `.envrc` contains machine-specific paths and is excluded from version control.
-   The `.envrc` sources the Local site's `app/.envrc` file.
-   The Local site must be running before executing integration tests.

### Running Tests

Always execute test commands from the repository root using `direnv exec .` to ensure the correct environment is loaded, including in non-interactive shells.

Run the test suite:

```bash
direnv exec . composer test
```

Run a specific test:

```bash
direnv exec . composer test -- --filter Test_Class_Name
```

Initialize the WordPress testing infrastructure only when necessary:

```bash
direnv exec . composer install-tests
```

### Constraints

-   Always use the dedicated `wordpress_test` database.
-   Never run integration tests against the development database.
-   Do not install alternative PHP, MySQL, or WordPress environments.
-   Do not modify machine-specific environment configuration.
-   If the environment is unavailable or unauthorized, report the blocker to the developer.
