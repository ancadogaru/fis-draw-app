# Setting up a dev, staging or production server (no Docker)

One Ubuntu 24.04 instance per environment on Infomaniak Public Cloud (2 vCPU, 4 GB, floating IP,
security group allowing 80 and 443 from anywhere and 22 from GitHub's runners and the FIS office). The pipelines in `.github/workflows` deploy to it
over SSH; this page is the one-time setup. Run the commands as root.

## 1. Packages

```bash
add-apt-repository -y ppa:ondrej/php && apt-get update
apt-get install -y nginx mysql-server-8.0 curl unzip \
  php8.4-fpm php8.4-cli php8.4-mysql php8.4-mbstring php8.4-intl php8.4-xml php8.4-curl php8.4-bcmath
```

(MySQL 8.4 from the MySQL APT repository is preferred, to match CI; 8.0 works. Production uses
Infomaniak's MySQL service instead, so leave `mysql-server` out there and install `mysql-client` for the migrator.)

## 2. The deploy user and the folders

```bash
adduser --system --group --shell /bin/bash --home /srv/fis-draw fisdraw
install -d -o fisdraw -g fisdraw /srv/fis-draw/{incoming,releases,shared,shared/storage}
install -m 600 -o fisdraw -g fisdraw /dev/null /srv/fis-draw/shared/.env
```

Put the pipeline's public key in `/srv/fis-draw/.ssh/authorized_keys` (owner fisdraw, mode 600).
The matching private key is the GitHub Environment secret `DEPLOY_SSH_KEY`.

## 3. Configuration: /srv/fis-draw/shared/.env

Start from `api/.env.example`. At least:

```
APP_ENV=production          # or staging / dev
APP_DEBUG=false
APP_KEY=base64:...          # php artisan key:generate --show
APP_URL=https://draw-dev.example.org
DB_CONNECTION=mysql
DB_HOST=127.0.0.1           # production: the Infomaniak MySQL host
DB_DATABASE=fis_draw
DB_USERNAME=fis_app
DB_PASSWORD=...
QUEUE_CONNECTION=sync       # no jobs are queued; there is no queue worker
MAIL_MAILER=smtp            # plus the SMTP settings for alert emails
```

The draw signing key is created on first start in `shared/storage/app/keys/`; back it up.
The database user needs ALTER/CREATE/TRIGGER for the migrations.

## 4. PHP-FPM, nginx, services, sudo

```bash
cp deploy/linux/php-fpm-fis-draw.conf /etc/php/8.4/fpm/pool.d/fis-draw.conf
cp deploy/linux/nginx-fis-draw.conf /etc/nginx/sites-available/fis-draw
ln -s /etc/nginx/sites-available/fis-draw /etc/nginx/sites-enabled/ && rm -f /etc/nginx/sites-enabled/default
cp deploy/linux/systemd/*.service /etc/systemd/system/ && systemctl daemon-reload
systemctl enable fis-draw-scheduler
visudo -cf deploy/linux/sudoers-fisdraw && install -m 440 deploy/linux/sudoers-fisdraw /etc/sudoers.d/fisdraw
systemctl restart php8.4-fpm nginx
```

TLS: `apt-get install -y certbot python3-certbot-nginx && certbot --nginx -d <host>`.
The scheduler starts working after the first deploy creates `/srv/fis-draw/current`.

## 5. GitHub

In the repository, Settings > Environments: `dev`, `staging`, `production`, each with

| Name | Kind | Value |
| --- | --- | --- |
| `DEPLOY_HOST` | secret | the server's host name |
| `DEPLOY_USER` | secret | `fisdraw` |
| `DEPLOY_SSH_KEY` | secret | the private key from step 2 |
| `DEPLOY_KNOWN_HOSTS` | secret | output of `ssh-keyscan <host>` |
| `APP_URL` | variable | `https://<host>`, used by the smoke test |

For `production`, also add Required reviewers. `scripts/github/protect-master.sh` creates the
environments, limits production to master, and protects master.

## What a deploy does on the server

`deploy/linux/deploy.sh <sha>`: unpack into `releases/<sha>`, link the shared `.env` and
storage, cache config and routes, migrate, switch the `current` symlink atomically, reload
PHP-FPM, restart the scheduler, check `/health/ready`, and put the previous
release back if the check fails. The last 5 releases are kept for a manual rollback:
`ln -sfn /srv/fis-draw/releases/<old-sha> /srv/fis-draw/current` and the same reload.
