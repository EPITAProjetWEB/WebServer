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

## Billing (Stripe sandbox)

Every account gets **10 free AI requests**. Users can then buy credit packs (one credit pays for one request, and credits never expire) or subscribe to **AI Unlimited** (€9.99/month) for unlimited requests. They manage all of this in **Settings → Billing**, which shows the requests left, the subscription status and the purchase history. Payments go through Stripe Checkout in test mode, and every payment produces an invoice in two forms: a Factur-X PDF (PDF/A-3 with the XML embedded) and a standalone EN 16931 (CII) XML. The packs, prices, VAT rate and seller details are in `config/billing.php`.

Administrators manage billing from the admin space:

- **Administration → Billing** (`billing.view_all`) shows revenue, paid and complimentary subscribers, and the latest payments of every user, with search and invoice downloads.
- The **user page** gets a billing panel with the user's balances, payments and invoices, and the history of their AI requests and balance changes. With `billing.adjust`, administrators can add or remove free requests and credits (with a reason) and give a complimentary subscription. That is a real Stripe subscription with a 100% coupon, optionally ending on a chosen date, and it can be revoked at any time. Paid subscriptions are only ever cancelled by their owner.

Every AI request and balance change is recorded in `ai_credit_movements`.

Future AI features call `App\Services\Billing\AiRequestQuota::consume($user)` before each request. It throws `InsufficientAiCreditsException` when nothing is left.

### Local setup

1. Copy the test keys from <https://dashboard.stripe.com/test/apikeys> to `STRIPE_KEY` and `STRIPE_SECRET` in `.env`.
2. Create the subscription product, its price and the 100% complimentary coupon, then copy the printed `STRIPE_SUBSCRIPTION_PRICE` line to `.env`:

   ```sh
   php artisan billing:setup-stripe
   ```

3. Forward the webhooks with the [Stripe CLI](https://docs.stripe.com/stripe-cli), and copy the `whsec_…` secret it prints to `STRIPE_WEBHOOK_SECRET`:

   ```sh
   stripe listen --forward-to localhost:8000/stripe/webhook \
     --events checkout.session.completed,customer.subscription.created,customer.subscription.updated,customer.subscription.deleted,customer.updated,customer.deleted,invoice.payment_succeeded,invoice.payment_action_required,payment_method.automatically_updated
   ```

   Recent Stripe CLI versions refuse `--forward-to` without `--events`. The list matches the events in `config/cashier.php`.

4. Pay with the test card `4242 4242 4242 4242`, any future expiry date and any CVC.

The webhooks are the source of truth. A credit pack is also fulfilled on the Checkout success page, so credits appear even without `stripe listen`. A subscription, however, only becomes active once its webhook arrives.

### Production

Set the same variables, then register the webhook endpoint (`https://<domain>/stripe/webhook`) with the required events and copy its signing secret to `STRIPE_WEBHOOK_SECRET`:

```sh
php artisan cashier:webhook
```

Invoices are written to `storage/app/private/invoices`, which must be kept and backed up.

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
| `laravel/cashier`                    | Stripe payments and subscriptions    |
| `barryvdh/laravel-dompdf`            | Invoice PDF rendering                |
| `horstoeko/zugferd`                  | Factur-X / EN 16931 e-invoices       |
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
