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

## First administrator

A fresh installation has no users. Access is controlled by profiles (`admin`, `user`) and their permissions, which are created automatically with the first administrator. You can also create or sync them with `php artisan db:seed --class=RbacSeeder`. Create the administrator in one of two ways.

### From the command line

```sh
php artisan app:create-admin
```

The command asks for the name, email address and password, and creates a user with the `admin` profile and a verified email address. It applies the same validation rules as registration. For scripted installs, pass `--name`, `--email` and `--password`. Avoid `--password` on a shared machine, because it stays in the shell history. Run the command again to add more administrators.

### By registering with the setup token

While no administrator exists, the registration page asks for a **setup token**. The server generates it on the first visit to `/register`, stores it in `storage/app/private/administrator-setup-token` and writes it once to the logs as a warning:

```text
No administrator exists yet. Register the first account with this setup token to become administrator: <token>
```

Read it with `tail storage/logs/laravel.log`, or with `php artisan pail` during development. Register with the token to become the administrator. Registration is refused without the correct token, so nobody else can take the administrator account by registering first. The token is deleted once an administrator exists. Later registrations no longer ask for it, and those accounts get the standard `user` profile.

`LOG_LEVEL` must be `warning` or lower for the token to appear in the logs. Otherwise, read the token file or use `app:create-admin`.

### Development data

`php artisan db:seed` creates the profiles and permissions in every environment. In the `local` and `testing` environments, it also creates the administrator `test@example.com` with the password `password`.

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
php artisan app:create-admin           # Create an administrator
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

After pulling changes in development:

```sh
composer install
npm install
php artisan migrate
```

## Production deployment

These steps deploy to a Debian or Ubuntu server with Apache 2.4 and `mod_php`, with the application in `/var/www/WebServer`. Run the commands from that directory. Replace `example.com` with your domain.

### 1. Install the system packages

Install PHP 8.4 with the extensions listed in [Linux](#linux), plus `libapache2-mod-php8.4`, Apache, Composer, Node.js and LibreOffice Writer. Then enable URL rewriting:

```sh
sudo a2enmod rewrite
```

### 2. Get the code and install the dependencies

```sh
sudo git clone <repository-url> /var/www/WebServer
cd /var/www/WebServer
composer install --no-dev --optimize-autoloader
npm ci
npm run build
```

Node.js is only needed to build the assets in `public/build`.

### 3. Configure the environment

```sh
cp .env.example .env
php artisan key:generate
```

Then edit `.env`:

```ini
APP_NAME="WebServer"
APP_ENV=production
APP_DEBUG=false
APP_URL=https://example.com

LOG_LEVEL=warning

LIBREOFFICE_BINARY=/usr/bin/soffice

MAIL_MAILER=smtp
MAIL_HOST=...
MAIL_PORT=587
MAIL_USERNAME=...
MAIL_PASSWORD=...
MAIL_FROM_ADDRESS="no-reply@example.com"
```

- Never set `APP_DEBUG=true` in production, because error pages would show secrets.
- Generate `APP_KEY` only once. A new key logs everyone out and makes encrypted data unreadable, including the two-factor secrets.
- `LOG_LEVEL` must be `warning` or lower for the [setup token](#by-registering-with-the-setup-token) to be logged.
- Configure a real mailer, because registration sends an email verification link.

### 4. Create the database

```sh
touch database/database.sqlite
php artisan migrate --force
```

`--force` is required, because Laravel asks for confirmation before migrating in production. The permissions and profiles are created along with the first administrator, so no seeding is needed. Do not run `php artisan db:seed` without `--class=RbacSeeder` in production.

### 5. Set the file permissions

Apache runs as `www-data`, which must be able to write the logs, the cache, the uploaded documents and the SQLite database, as well as its directory:

```sh
sudo chown -R www-data:www-data storage bootstrap/cache database
```

Run this again after running `artisan` as `root`, because files created by `root` cannot be written by Apache.

### 6. Configure Apache

Point the virtual host at `public/`, not the project root. Otherwise `.env` and the database could be downloaded:

```apache
<VirtualHost *:80>
    ServerName example.com
    DocumentRoot /var/www/WebServer/public

    <Directory /var/www/WebServer/public>
        AllowOverride All
        Require all granted
    </Directory>
</VirtualHost>
```

Enable HTTPS, for example with Certbot:

```sh
sudo apt install -y certbot python3-certbot-apache
sudo certbot --apache -d example.com
```

Passkeys only work over HTTPS.

Documents can be up to 10 MB (`DOCUMENTS_MAX_UPLOAD_KB`), which is above the PHP default. In `/etc/php/8.4/apache2/php.ini`, set:

```ini
upload_max_filesize = 12M
post_max_size = 16M
```

Then reload Apache:

```sh
sudo systemctl reload apache2
```

### 7. Run the queue worker and the scheduler

The scheduler queues the hourly document integrity check, and the queue worker runs it. Create `/etc/systemd/system/webserver-queue.service`:

```ini
[Unit]
Description=WebServer queue worker
After=network.target

[Service]
User=www-data
Group=www-data
WorkingDirectory=/var/www/WebServer
ExecStart=/usr/bin/php artisan queue:work --sleep=3 --tries=3 --max-time=3600
Restart=always

[Install]
WantedBy=multi-user.target
```

Then start it, and add the scheduler to the crontab of `www-data`:

```sh
sudo systemctl enable --now webserver-queue
echo '* * * * * cd /var/www/WebServer && php artisan schedule:run >> /dev/null 2>&1' | sudo crontab -u www-data -
```

### 8. Cache the configuration

```sh
php artisan optimize
```

This caches the configuration, routes, events and views. Run it again after every change to `.env`, because the cached configuration ignores the file.

### 9. Create the first administrator

Follow [First administrator](#first-administrator): run `php artisan app:create-admin`, or open `/register` and use the setup token from `storage/logs/laravel.log`.

### Updating production

```sh
cd /var/www/WebServer
php artisan down
git pull
composer install --no-dev --optimize-autoloader
npm ci
npm run build
php artisan migrate --force
php artisan optimize
php artisan queue:restart
sudo chown -R www-data:www-data storage bootstrap/cache database
php artisan up
```

`php artisan down` shows a maintenance page during the update. `queue:restart` makes the worker reload the new code after its current job.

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
