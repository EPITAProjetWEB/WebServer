# WebServer

A Laravel 13 web application built on the Livewire starter kit: Livewire 4, Flux UI, Fortify authentication (including two-factor and passkeys), Tailwind CSS 4 and Vite+.

## Requirements

| Tool     | Version                                  | Notes                                            |
| -------- | ---------------------------------------- | ------------------------------------------------ |
| PHP      | 8.4 or later                             | The locked dependencies require it               |
| Composer | 2.x                                      |                                                  |
| Node.js  | `^22.18.0`, `^24.11.0` or `>=26.0.0`     | Required by Vite+                                |
| npm      | Bundled with Node.js                     |                                                  |
| SQLite   | 3, with the PHP `pdo_sqlite` extension   | Default database, no server to run               |
| LibreOffice | Any recent version (`soffice` binary) | Converts uploaded DOCX documents to PDF          |

PHP also needs the usual Laravel extensions (`ctype`, `dom`, `fileinfo`, `mbstring`, `openssl`, `tokenizer`, `xml`, `zip`, ...). Run `composer check-platform-reqs` to verify your installation.

### macOS (Homebrew)

```sh
brew install php@8.4 composer node
brew install --cask libreoffice
```

Homebrew does not put `soffice` on the `PATH`, so set it in `.env`:

```ini
LIBREOFFICE_BINARY=/Applications/LibreOffice.app/Contents/MacOS/soffice
```

### Linux

Install PHP and Composer with the commands for your distribution.

Ubuntu (uses the `ondrej/php` PPA to get PHP 8.4):

```sh
sudo apt update
sudo apt install -y software-properties-common
sudo add-apt-repository -y ppa:ondrej/php
sudo apt update
sudo apt install -y php8.4-cli php8.4-mbstring php8.4-xml php8.4-curl php8.4-zip php8.4-sqlite3 composer git curl unzip
```

Fedora (42 or later):

```sh
sudo dnf install -y php-cli php-mbstring php-xml php-pdo php-process composer git curl unzip
```

Arch Linux:

```sh
sudo pacman -S --needed php php-sqlite composer git curl unzip
```

On Arch, also enable these extensions in `/etc/php/php.ini` by removing the leading `;`:

```ini
extension=iconv
extension=pdo_sqlite
extension=sqlite3
```

Install LibreOffice too. Only Writer is needed. For example, on Ubuntu:

```sh
sudo apt install -y --no-install-recommends libreoffice-writer-nogui
```

Then, on any distribution, install Node.js with [nvm](https://github.com/nvm-sh/nvm), as distribution packages can be too old:

```sh
curl -o- https://raw.githubusercontent.com/nvm-sh/nvm/v0.41.0/install.sh | bash
# Restart your terminal, then:
nvm install 24
```

## Setup

```sh
git clone <repository-url> WebServer
cd WebServer
composer setup
```

`composer setup` installs the PHP and JavaScript dependencies, creates `.env` from `.env.example` if it is missing, generates the application key, runs the migrations and builds the front-end assets.

It generates a new `APP_KEY` every time it runs, which invalidates existing sessions and encrypted data. Use it for the first installation only, and see [Updating](#updating) afterwards.

## Development

```sh
composer dev
```

This runs `php artisan dev`, which starts these processes together:

| Process | Command                    | Purpose                       |
| ------- | -------------------------- | ----------------------------- |
| server  | `php artisan serve`        | Application server            |
| queue   | `php artisan queue:listen` | Processes queued jobs         |
| logs    | `php artisan pail`         | Tails the application logs    |
| vite    | `npm run dev`              | Serves assets with hot reload |

The application is available at <http://localhost:8000>.

## Common commands

### Database

```sh
php artisan migrate                    # Apply pending migrations
php artisan migrate:fresh --seed       # Drop all tables, migrate and seed (destroys data)
php artisan make:migration <name>      # Create a migration
```

### Code generation

```sh
php artisan make:model <Name> -mf      # Model with migration and factory
php artisan make:controller <Name>     # Controller
php artisan make:livewire <name>       # Livewire component
php artisan make:test <Name>Test       # Pest feature test (add --unit for a unit test)
```

### Tests and code quality

```sh
composer test                          # Style check, static analysis and tests
php artisan test                       # Tests only
php artisan test --filter=<name>       # A subset of the tests
composer lint                          # Fix code style (Pint)
composer lint:check                    # Check code style without changing files
composer types:check                   # Static analysis (PHPStan, level 7)
```

Run `composer test` before pushing: the CI workflow runs the same checks.

### Front end

```sh
npm run dev                            # Vite+ dev server only
npm run build                          # Production build
```

### Debugging

```sh
php artisan tinker                     # Interactive REPL
php artisan route:list                 # List the routes
php artisan optimize:clear             # Clear all caches
```

## Updating

After pulling changes:

```sh
composer install
npm install
php artisan migrate
```

## Dependencies

Exact versions are pinned in `composer.lock` and `package-lock.json`.

### PHP

| Package                              | Purpose                              |
| ------------------------------------ | ------------------------------------ |
| `laravel/framework`                  | Framework                            |
| `livewire/livewire`, `livewire/flux` | Reactive components and UI kit       |
| `livewire/blaze`                     | Blade rendering optimisation         |
| `laravel/fortify`                    | Authentication back end              |
| `laravel/ai`                         | AI SDK                               |
| `laravel/tinker`                     | REPL                                 |
| `pestphp/pest` (dev)                 | Testing                              |
| `larastan/larastan` (dev)            | Static analysis                      |
| `laravel/pint` (dev)                 | Code style                           |
| `laravel/pail` (dev)                 | Log tailing                          |

### JavaScript

| Package                              | Purpose                       |
| ------------------------------------ | ----------------------------- |
| `vite-plus`, `laravel-vite-plugin`   | Asset bundling and dev server |
| `tailwindcss`, `@tailwindcss/vite`   | Styling                       |
| `@laravel/passkeys`                  | Passkey (WebAuthn) client     |
| `@laravel/multiplex`                 | Process runner for `dev`      |

`.npmrc` sets `ignore-scripts=true`, so package install scripts are not run.

## License

See [LICENSE](LICENSE).
