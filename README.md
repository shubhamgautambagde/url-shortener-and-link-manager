<div align="center">

# 🔗 LinkPulse — URL Shortener & Link Manager

**Short links with custom slugs, click analytics and an anti-abuse design.**

[![PHP](https://img.shields.io/badge/PHP-8.1%2B-777BB4?logo=php&logoColor=white)](https://www.php.net/)
[![MySQL](https://img.shields.io/badge/MySQL-8-4479A1?logo=mysql&logoColor=white)](https://www.mysql.com/)
[![Live Demo](https://img.shields.io/badge/Live%20Demo-Open%20in%20browser-2563eb)](https://shubhamgautambagde.github.io/url-shortener-and-link-manager/demo/)
[![No Dependencies](https://img.shields.io/badge/Dependencies-None-16a34a)](#-tech-stack)

### 🚀 [Live Demo →](https://shubhamgautambagde.github.io/url-shortener-and-link-manager/demo/)

*Create short links with UTM tagging, expiry, click caps and passwords, import in bulk, simulate tracked visits, and run the JSON API against your demo links. The full app is core PHP + MySQL with no framework, no Composer and no CDN.*

</div>

---

## ✨ Features

### 🔗 Link management
- Random slugs (unambiguous alphabet, collision retry) + custom slugs (3–64 chars, reserved-word blocklist). Short links look like `https://your-domain/?r=go&s=slug` — query-string routing works on any PHP host without rewrite rules.
- Destination validation: http/https only (`javascript:`/`data:`/`file:` rejected), no embedded credentials, localhost/private-IP destinations blocked.
- Title/notes/tags, expiry date, click cap, password-protected links (hashed password + unlock page), enable/disable, delete, edit destination. Bulk create via CSV paste (≤200 rows, per-row errors) and a UTM builder helper.
### 📊 Redirects & analytics
- Fast 302 redirect; click recorded with time, referrer + domain, coarse device/browser, hashed IP/UA (raw IPs never stored); respects expiry/cap/disabled/password.
- Per-link and dashboard analytics: total clicks, per-day chart, referrer-domain/device/browser splits, labeled unique-visitor estimate. CSV export of links and clicks (formula-injection guarded). **Country is never faked** — GeoIP is not connected.
### 🛡️ Safety, API & platform
- Safety interstitial per link (owner/admin), auto-applied after 3 abuse reports by default. Public abuse report form → admin queue → disable / interstitial / dismiss.
- Token-authenticated JSON API (create/list/stats); only a SHA-256 hash of the token is stored, shown once.
- **Link creation is account-only** (anti-abuse choice); redirects and abuse reports are public. Accounts, admin moderation and audit log included; first user = admin.

## 🛠 Tech Stack

| Layer | Technology |
|---|---|
| Backend | Core PHP 8.1+ (8.3 tested, no framework, no Composer) |
| Database | MySQL 8 via PDO prepared statements (InnoDB / utf8mb4) |
| Demo fallback | SQLite with a clearly labeled DEMO banner when `config/config.php` is absent |
| Frontend | Vanilla HTML/CSS/JS |
| Hosting | cPanel / shared hosting friendly |

## 💰 Pricing (sample — owner-editable)

| Plan | Price | Includes |
|---|---:|---|
| Free | ₹0/month | 100 short links, click analytics, custom slugs |
| Pro | ₹999/month | 2,000 short links, password links + expiry, bulk import + CSV export, API access |
| Team | ₹2,499/month | 20,000 short links, everything in Pro, priority support (owner to provide) |

> Sample pricing in ₹ — the owner sets real prices before launch. **Payment gateway is not connected** in this build; an admin assigns plans manually until the owner connects one. The placeholder brand “LinkPulse” can be renamed via `app_name` in config.

## 📦 Installation

### Quick demo (no MySQL needed)

```bash
php -S 127.0.0.1:1834 -t public
```

Without `config/config.php` the app runs in labeled **SQLite demo mode** (`storage/demo.sqlite`). Register the first account — it becomes admin.

### Production (cPanel / shared hosting)

1. Select **PHP 8.1+** with `pdo_mysql`, `mbstring`, `openssl`, `fileinfo`, `zip` and `json`. Create a MySQL database and a least-privilege user.
2. Upload the project and point the domain/subdomain document root at `public/` if possible (the root `.htaccess` routes to `public/` and blocks private directories on Apache; add equivalent rules on Nginx).
3. Open `install.php` and enter your brand and MySQL details — it tests the connection, writes `config/config.php` and creates tables without dropping data. Manual alternative: copy `config/config.example.php` to `config/config.php`, or import `database/schema.sql`.
4. Register in the app — the first user becomes admin. **Delete `public/install.php` afterwards.**
5. Point a short domain at the app and set `base_url` for branded short links. Optional daily cron: `php scripts/cron.php`. Note: hostname destinations are not DNS-resolved at create time — see the security notes.
6. Enable HTTPS and replace the sample pricing, placeholder privacy/terms and brand before charging anyone.

## 🧪 Demo vs Full App — Honest Limits

| | Browser demo (`demo/`) | Full PHP app |
|---|---|---|
| Short links | Demo domain `lnk.example.com`; visits simulated and recorded locally | Real 302 redirects from your domain |
| Analytics | Your real device/browser type; referrer labeled as simulation | Time, referrer domain, device/browser, hashed IP/UA |
| JSON API | Simulated against your demo links with real JSON responses | Token-authenticated API on your server |
| GeoIP country | Not shown — never faked | Not connected — add a GeoIP database to enable |
| Email / payments | Not connected | Not connected — reset links on-screen in demo mode only; plans are admin-assigned |

Nothing is faked: unconnected services are labeled in the UI and in this README, and sample data is marked as sample.

## 📁 Project Structure

```text
app/bootstrap.php        config, PDO, schema, auth, link logic, layout
public/index.php         front controller (?r= routes, JSON API)
public/install.php       one-time MySQL installer (self-locking)
public/assets/           style.css, app.js
config/config.example.php  config template (no secrets)
database/schema.sql      MySQL 8 reference schema
storage/private|logs/    private files (contents gitignored)
scripts/cron.php         cleanup
tests/run.php, tests/smoke.sh
demo/index.html          standalone interactive browser demo
```

## 🔐 Security

- No live `config.php`, `.env` or secrets in this repo; `.gitignore` blocks `config/config.php`, `.env*`, SQLite databases, private storage contents and logs.
- CSRF on every POST (token API exempt because it requires the token), output escaping, ownership check on every link, prepared statements, login throttling (8 failures/15 min), report rate limit (5/hour/IP-hash).
- Reset/API tokens hashed; session cookie HttpOnly + SameSite=Lax (+Secure on HTTPS). Keep `app_salt` secret.
- Known limit: hostname destinations are not DNS-resolved at create time (private-IP blocking covers literal IPs, localhost and .local/.internal). A public hostname could still resolve privately — add resolver checks / a blocklist service if that matters for your deployment.

## 🧪 Tests

```bash
php tests/run.php     # 61 unit tests on temp SQLite
bash tests/smoke.sh   # HTTP smoke on port 1834 (create link, 302 + click, API, report)
find . -name '*.php' -exec php -l {} \;
```

The MySQL path uses the same portable SQL as the fully tested SQLite demo; verify against your MySQL server during installation.

## 🗺 Roadmap / Owner Setup

- [ ] Connect GeoIP for country analytics (owner database/API)
- [ ] Add DNS-resolution checks / a blocklist service for destinations
- [ ] Connect email (SMTP/API) and a payment gateway; replace sample pricing
- [ ] Replace placeholder brand, privacy and terms

---

<div align="center">

**Built by Shubham Bagde** · LinkPulse — URL Shortener & Link Manager

[Live Demo](https://shubhamgautambagde.github.io/url-shortener-and-link-manager/demo/)

</div>
