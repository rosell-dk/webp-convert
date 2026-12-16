# Development

## Setting up the environment.

First, clone the repository:
```
cd whatever/folder/you/want
git clone https://github.com/rosell-dk/webp-convert.git
```

Then install the dev tools with composer:

```
composer install
```

If you don't have composer yet:
- Get it ([download phar](https://getcomposer.org/composer.phar) and move it to /usr/local/bin/composer)
- PS: PHPUnit requires php-xml, php-mbstring and php-curl. To install: `sudo apt install php-xml php-mbstring curl php-curl`


## Unit Testing
To run all the unit tests do this:
```
composer test
```
This also runs tests on the builds.


Individual test files can be executed like this:
```
composer phpunit tests/Convert/Converters/WPCTest.php
composer phpunit tests/Serve/ServeConvertedTest.php
```

**Running tests in Docker**

`composer test-docker` builds the image from the Dockerfile and runs the suite using the
host `vendor/` (no `composer install` inside the container needed). See
[Docker test service](#docker-test-service) for details and single-file runs.



## Coding styles
WebPConvert complies with the [PSR-2](https://www.php-fig.org/psr/psr-2/) coding standard.

To validate coding style of all files, do this:
```
composer phpcs src
```

To automatically fix the coding style of all files, using [PHP_CodeSniffer](https://github.com/squizlabs/PHP_CodeSniffer), do this:
```
composer phpcbf src
```

Or, alternatively, you can fix with the use the [PHP-CS-FIXER](https://github.com/FriendsOfPHP/PHP-CS-Fixer) library instead:
```
composer cs-fix
```

## Running all tests in one command
The following script runs the unit tests, checks the coding styles, validates `composer.json` and runs the builds.
Run this before pushing anything to github. "ci" btw stands for *continuous integration*.
```
composer ci
```

## Generating api docs
Install phpdox and run it in the project root:
```
phpdox
```

## Issue triage
See [development/triage.md](development/triage.md) for the current issue
queue, priority labels and release scope.

## Committing
Before committing, first make sure to:
- run `composer ci`

## Releasing
Before releasing:
- Update the version number in `Converters/AbstractConverter.php` (search for "WebP Convert")
- Make sure that ci build is successful

When releasing:
- update the [webp-convert-concat](https://github.com/rosell-dk/webp-convert-concat) library
- consider updating the require in the composer file in libraries that uses webp-convert (ie `webp-convert-cloud-service` and `webp-express`)



### Docker test service

`docker-compose.yaml` defines a `test` service that builds from the Dockerfile, mounts
this checkout at `/app`, and runs `composer test-no-cov`. It uses the host `vendor/`, so
dependencies only need to be installed on the host.

```bash
composer test-docker
docker compose run --rm --build test php vendor/bin/phpunit tests/Convert/Converters/GdTest.php
```
