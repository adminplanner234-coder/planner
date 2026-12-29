# Action Plan Tracker (Laravel + XAMPP MySQL): Unsaon pag-setup

Kini ang Action Plan Tracker (`action-plan-tracker (13).html`) nga gi-convert ngadto sa **Laravel 13**.
Pareho ra gihapon ang mga screen ug features. Ang data karon naa na sa **MySQL sa XAMPP** (database: `action_planner`),
dili na sa browser.

---

## Unsa ang kinahanglan

| Kinahanglan | Nganong kinahanglan | I-check |
| --- | --- | --- |
| **XAMPP** | MySQL/MariaDB (database) ug phpMyAdmin | `sudo /opt/lampp/lampp status` |
| **PHP 8.3 o mas bag-o** | Ang Laravel 13 dili modagan sa PHP 8.2 | `php -v` (dapat 8.3 o 8.4) |
| **Composer** | Mag-install sa Laravel packages | `composer --version` |

> **Importante:** Ang PHP nga apil sa XAMPP kay **8.2.12**, ug kulang kana para sa Laravel 13.
> Ang XAMPP gamiton ra para sa **MySQL** ug **phpMyAdmin**. Ang system app padaganon gamit ang
> PHP 8.4 sa imong computer (`/usr/bin/php`) pinaagi sa `php artisan serve`.
>
> Kung Kali/Ubuntu/Debian ug wala pay PHP extensions, i-install:
> `sudo apt install php php-mysql php-mbstring php-xml php-curl php-zip php-intl`

---

## Step 1: Start ang MySQL sa XAMPP

```bash
sudo /opt/lampp/lampp start
```

Kini mag-start sa Apache (para sa phpMyAdmin) ug MySQL. Kung MySQL ra ang gusto: `sudo /opt/lampp/lampp startmysql`.

## Step 2: Himoa ang database `action_planner`

**Paagi A: phpMyAdmin**

1. Ablihi ang <http://localhost/phpmyadmin>
2. I-click ang **New** sa wala nga bahin.
3. Database name: `action_planner`. Collation: `utf8mb4_unicode_ci`.
4. I-click ang **Create**.

**Paagi B: Terminal**

```bash
/opt/lampp/bin/mysql -u root -e "CREATE DATABASE action_planner CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
```

> Ang daan nga database nga `action_plan_tracker` wala gihilabti. Lahi kini nga database.

## Step 3: I-install ang project

```bash
cd /home/rafael/Music/planner
composer install
cp .env.example .env        # kung wala pa'y .env
php artisan key:generate
```

## Step 4: I-check ang database settings sa `.env`

Ablihi ang `.env` ug siguroa nga mao ni (default sa XAMPP: user `root`, walay password):

```env
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=action_planner
DB_USERNAME=root
DB_PASSWORD=
```

## Step 5: Himoa ang mga table ug i-load ang demo data

```bash
php artisan migrate --seed
```

Kini maghimo sa tanang table (users, plans, indicators, allocations, submissions, activities, history, notifications…)
ug mag-load sa sample data: ang 2026 ug 2027 nga plan, 61 ka indicators, 13 ka accounts, ug ang mga report.
Pareho ra kini sa sample data sa original HTML.

## Step 6: Padagana ang system

```bash
php artisan serve
```

Dayon ablihi sa browser: **<http://127.0.0.1:8000>**

> Kung gigamit na ang port 8000 (pananglitan, naay laing project nga nagdagan), gamita ang laing port:
> `php artisan serve --port=8010` → <http://127.0.0.1:8010>

## Step 7: Paghimo og admin account, dayon sign in

```bash
php artisan tracker:create-admin --email=admin@dti-bohol.local --name="Administrator"
```

Mo-generate kini og password ug ipakita kini **kausa ra**, busa i-save dayon. Kung gusto nimo ikaw ang mopili sa password,
dugangi og `--password="imong-password"` (dapat 8 characters o labaw pa).

> **Nakalimtan ang admin password?** Padagana ra pag-usab ang parehong command uban ang parehong email.
> Mag-set kini og bag-ong password, ug himoon kining active nga admin.
>
> **Importante:** Ang `php artisan migrate:fresh --seed` mopapas sa **tanang** users, apil ang admin.
> Human ana, padagana pag-usab ang `tracker:create-admin`.

Ipakita sab ang **username**: mao na ang gamiton sa pag-sign in, dili na ang email. Kung gusto nimo ikaw ang mopili,
dugangi og `--username=imong.username`.

Gamita ang admin account aron makahimo og accounts para sa mga employee: **Users → Add user**.
Usa ka assigned area = usa ka account, busa ang tawo nga daghan og area kay naay username ug password kada area.

### Ang demo accounts

Gitago na ang demo accounts sa sign-in page (`TRACKER_DEMO_MODE=false`), pero naa gihapon sila sa database uban ang
sample data, ug ang password nila kay `demo1234`:
`rosariolim` (admin), `juandelacruzncTagbilaran` (NC Tagbilaran, SDD), `carlomendozaProvincialOffice` (Provincial Office, CPD), ug uban pa.
Makita ang tanang username sa **Users** screen.
Kung tinuod na nga gamit, i-archive sila sa **Users** screen (ang **Archive** nga button). Mabalik ra sila, o mapapas gyud, didto sa **Archive** nga tab.

---

## Asa makit-an ang matag page (lahi nga folder kada page)

Ang matag page kay naa sa iyang **kaugalingong folder**. Ang matag folder adunay duha ka file:

- `index.blade.php`: ang page mismo (gamit ang layout nga naay side menu ug top bar)
- `script.blade.php`: ang JavaScript sa maong screen

```
resources/views/
├── layouts/
│   ├── app.blade.php              ← side menu, top bar, notifications (para sa naka-sign in)
│   └── guest.blade.php            ← layout sa sign-in page
├── auth/login/                    ← Sign in            /login
├── pages/
│   ├── employee/
│   │   ├── my-targets/            ← My targets         /my-targets
│   │   ├── report/                ← Report accomplishments  /report
│   │   ├── submissions/           ← My submissions     /submissions
│   │   ├── activities/            ← Activities & budget /activities
│   │   └── my-report/             ← My report          /my-report
│   ├── admin/
│   │   ├── dashboard/             ← Dashboard          /dashboard
│   │   ├── review/                ← Review submissions /review
│   │   ├── indicators/            ← Indicators         /indicators
│   │   ├── allocation/            ← Target allocation  /allocation
│   │   ├── reports/               ← Reports            /reports
│   │   ├── users/                 ← Users              /users
│   │   └── plans/                 ← Plan years         /plans
│   └── shared/                    ← para sa admin ug employee
│       ├── history/               ← History            /history
│       └── settings/              ← Settings           /settings
└── components/                    ← icon, logo, avatar
```

Ubang importante nga folder:

| Folder / file | Unsa ang sulod |
| --- | --- |
| `routes/web.php` | Tanang page ug API routes |
| `app/Http/Controllers/Pages/` | Mga controller nga mo-abli sa matag page |
| `app/Http/Controllers/Api/` | Ang backend: pag-save sa reports, review, indicators, users, files… |
| `app/Services/Tracker.php` | Plan year, history, notifications ug uban pang shared nga logic |
| `app/Models/` | Mga table: Plan, Indicator, Allocation, Submission, Activity, AuditLog… |
| `database/migrations/` | Ang structure sa mga table |
| `database/seeders/DemoDataSeeder.php` | Ang demo/sample data |
| `public/assets/css/tracker.css` | Ang design (pareho sa original) |
| `public/assets/js/core/` | Shared nga JavaScript: `api.js` (mo-tawag sa Laravel), `app.js` (menu ug navigation), utils, calc, components |
| `config/tracker.php` | Settings sa tracker (office, divisions, menu, file size…) |
| `storage/app/private/proofs/` | Ang mga proof file nga gi-upload |

---

## Settings sa `.env`

| Setting | Unsa ni |
| --- | --- |
| `TRACKER_OFFICE` | Ngalan sa office (makita sa sign-in, side menu ug reports) |
| `TRACKER_DEMO_TODAY=2027-05-12` | Ang system mag-pretend nga mao ni ang petsa karon para naay data ang 2027 plan. **Himoang blangko** (`TRACKER_DEMO_TODAY=`) para gamiton ang tinuod nga petsa. |
| `TRACKER_TIMEZONE` | Default `Asia/Manila` |
| `TRACKER_DEMO_MODE=false` | Naka-off: tago ang demo accounts sa sign-in page ug ang **Reset demo data** button. Himoang `true` kung gusto nimo i-demo ang system. |
| `MAIL_MAILER=log` | Wala pa na-set up ang email, so dili ma-send ang sign-in details (moingon ang system nga wala ma-send). Tan-awa ang **Pag-send ug email** sa ubos. |

Human sa pag-usab sa `.env`, padagana: `php artisan config:clear`

### Pag-send ug email (sign-in details sa employees)

Kung maghimo ang admin ug account, ang username, assigned area ug password ma-email sa employee. Para mo-send gyud,
ibutang ni sa `.env` (Gmail nga example):

```ini
MAIL_MAILER=smtp
MAIL_SCHEME=null
MAIL_HOST=smtp.gmail.com
MAIL_PORT=587
MAIL_USERNAME=office@gmail.com
MAIL_PASSWORD="abcd efgh ijkl mnop"
MAIL_FROM_ADDRESS=office@gmail.com
```

- Ang `MAIL_PASSWORD` kay **App Password**, dili ang ordinaryo nga Gmail password. I-on una ang 2-Step Verification
  sa Google account, dayon himo ug App Password sa <https://myaccount.google.com/apppasswords>.
- Ang link sa email mao ang address nga gigamit sa admin sa pag-abli sa system. Kung `127.0.0.1`, sa computer ra sa admin
  mo-abli ang link.

### Ikaduha nga database: Supabase

Ang **MySQL** mao gihapon ang main database. Ang **Supabase** (PostgreSQL) kay kopya: parehas nga tables (parehas nga
migrations) ug parehas nga data.

1. Himo ug **bag-o ug blangko** nga project sa <https://supabase.com>. Gamita ang database password nga letra ug numero ra.
2. Sa project, i-click ang **Connect**, pilia ang **Session pooler**, ug kopyaha ang host ug user ngadto sa `.env`:

```ini
SUPABASE_DB_HOST=aws-0-ap-southeast-1.pooler.supabase.com
SUPABASE_DB_PORT=5432
SUPABASE_DB_DATABASE=postgres
SUPABASE_DB_USERNAME=postgres.abcdefghijklmnop
SUPABASE_DB_PASSWORD="ang database password"
```

3. Padagana: `php artisan tracker:copy-to-supabase`. Siya ang mohimo sa tables ug mokopya sa tanang data.

Human ana, kada save sa system kay mo-update sad ang Supabase sa background. Kung walay internet, ma-save gihapon sa MySQL,
ug ang sunod nga save ang mo-apas sa tanan (o padagana pag-usab ang command). Ang errors naa sa `storage/logs/laravel.log`.

- One way ra: ang usbon diretso sa Supabase kay mapulihan sa data sa MySQL sa sunod nga kopya.
- Dili makopya ang sessions ug cache, ug ang proof files mismo (naa ra sa `storage/app/private/proofs`; ang ilang listahan ra ang makopya).
- Para i-off, blangkoha ang `SUPABASE_DB_HOST`.
- Kung online na ang system (tan-awa sa ubos), **kinahanglan naka-off na ni**, kay ang Supabase na ang tinuod nga data.
  Mo-balibad sad ang system sa pagkopya kung naay naggamit sa online.

### I-online ang system: Vercel

Sa Vercel, ang **Supabase** ang main database ug ang proof files naa sa **Supabase Storage** (hangtod 4 MB kada file).
Ang system sa imong computer kay naa gihapon sa MySQL ug lahi na ang data.

1. I-push ang code sa GitHub, dayon sa <https://vercel.com/new> i-import ang repository. Ang `Dockerfile.vercel` ug
   `vercel.json` na ang bahala sa tanang build settings, busa walay usbon didto.
2. Sa Supabase, **Storage > S3**, himo ug access key. Himo sad ug **private** nga bucket nga `tracker`.
3. Sa Vercel, **Environment Variables**, ibutang ni (ayaw gyud ibutang sa GitHub):

```ini
APP_KEY=                      # himoa: php artisan key:generate --show
SUPABASE_DB_HOST=             # parehas sa Session pooler
SUPABASE_DB_USERNAME=
SUPABASE_DB_PASSWORD=
SUPABASE_STORAGE_ENDPOINT=https://abcdefghijklmnop.storage.supabase.co/storage/v1/s3
SUPABASE_STORAGE_KEY=
SUPABASE_STORAGE_SECRET=
MAIL_MAILER=smtp              # ug ang ubang MAIL_ settings nga parehas sa .env
TRACKER_DEMO_TODAY=           # blangko = ang tinuod nga petsa karon
```

4. I-click ang **Deploy**. Kada push sa `main`, mo-deploy ug usab ang Vercel.

Human ana, automatic na ang pag-update sa online:

```bash
git add -A
git commit -m "Unsa ang giusab"
git push
```

Ang `git push` moadto sa `main`, dayon si Vercel na ang mo-build. Kung mapakyas ang build, magpabilin ang daan nga bersyon.
Dili apil sa push ang `.env` ug ang data sa MySQL.

- Kung mag-usab ug environment variable, i-**Redeploy** para mo-epekto.
- Kung naay bag-o nga migration, padagana una ni ayha i-push ang code:
  `SUPABASE_DB_HOST=ang-host php artisan migrate --database=supabase`
  Kung naay bag-o nga table, i-on ang **RLS** niini sa Supabase para dili siya mabasa sa publiko.
- Ang errors sa online makita sa Vercel: **Logs**.
- Ang `regions` sa `vercel.json` (`dub1`, Ireland) kay duol sa Supabase database. Usba kung lahi ang region sa imoha.

### Gidak-on sa system (fonts ug UI)

Ang tibuok system kay gipakita sa **90%** para dili kaayo dako tan-awon. Para usbon, ablihi ang
`public/assets/css/tracker.css` ug pangitaa ang `--zoom: .9;` sa ibabaw:

| Value | Resulta |
| --- | --- |
| `--zoom: 1;` | Original nga gidak-on (100%) |
| `--zoom: .9;` | 90%, ang karon |
| `--zoom: .85;` | Mas gamay pa |

Human sa pag-usab, i-refresh ang browser gamit ang **Ctrl+F5**. Ang matag user pwede pa sad mopili og
**Text size** ug **Compact** sa **Settings → Display**.

---

## Mapuslanon nga commands

```bash
php artisan serve                 # padagana ang system
php artisan migrate:fresh --seed  # IBALIK ang demo data (MAPAPAS ang tanang data, apil ang admin!)
php artisan tracker:create-admin  # paghimo og admin, o pag-set og bag-ong password sa admin
php artisan test                  # padagana ang automated tests
```

Kung `TRACKER_DEMO_MODE=true`, naa sad ang **Reset demo data** button sa top bar.

---

## Kung naay problema

| Error / problema | Solusyon |
| --- | --- |
| `SQLSTATE[HY000] [2002] Connection refused` | Wala nag-dagan ang MySQL. Step 1: `sudo /opt/lampp/lampp startmysql` |
| `Unknown database 'action_planner'` | Wala pa nahimo ang database. Step 2 |
| `Your PHP version (8.2.x) does not satisfy…` | Ang PHP sa XAMPP ang nagamit. Gamita ang system PHP: `/usr/bin/php artisan serve` |
| `Failed to listen on 127.0.0.1:8000` | Gigamit na ang port. `php artisan serve --port=8010` |
| Mo-balik sa sign-in page | Na-expire ang session o gi-archive ang account. Sign in balik. |
| Wala nausab ang settings human sa pag-edit sa `.env` | `php artisan config:clear` |
