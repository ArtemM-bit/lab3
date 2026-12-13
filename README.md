# Amazon Coffee — каталог кав'ярні

Адаптивний каталог кав'ярні: Vue 3 та Vite отримують товари з PHP API, який читає SQLite через PDO. Є пошук, категорії, сортування за ціною, кошик із збереженням у `localStorage` та навчальне оформлення замовлення.

Репозиторій: [ArtemM-bit/lab3](https://github.com/ArtemM-bit/lab3).

## Скриншот

![Каталог Amazon Coffee: товари, пошук, фільтри та кошик](docs/screenshot.jpg)

## Запуск

Потрібні PHP 8.2+ з `pdo_sqlite`, Composer і Node.js версії з `frontend/package.json`. PHP та Composer можна встановити з [офіційного сайту PHP](https://www.php.net/downloads.php?os=windows) і [Composer](https://getcomposer.org/download/). У Windows у `php.ini` потрібно ввімкнути `extension=pdo_sqlite` і вказати папку `ext` у `extension_dir`.

У першому терміналі підготувати базу та запустити бекенд:

```sh
cd backend
composer dump-autoload
composer db
composer serve
```

API доступне на `http://localhost:8000/api/products`. `composer db` додає відсутні початкові товари; повторний запуск не дублює їх, не перезаписує редагування та не видаляє інші записи.

Якщо у проєкті підготовлено переносні `.tools/php/php.exe` та `.tools/composer.phar`, у PowerShell замість системного Composer можна використовувати обгортку:

```powershell
cd backend
.\composer.ps1 dump-autoload
.\composer.ps1 db
.\composer.ps1 serve
```

Переносне середовище в `.tools/` не комітиться. Обгортка також працює зі встановленим системним Composer.

У другому терміналі з кореня проєкту запустити фронтенд:

```sh
cd frontend
npm ci
npm run dev
```

Застосунок відкривається за адресою `http://localhost:5173/`. Типова адреса API — `http://localhost:8000/api`; для іншої адреси створити `frontend/.env.local` за зразком `frontend/.env.example` і перезапустити Vite. При помилці API каталог показує повідомлення та кнопку повторного запиту; збережений кошик не очищається.

Бекенд читає змінні середовища `DB_DSN` та `CORS_ORIGIN` (типово `http://localhost:5173`). Типовий DSN вказує на абсолютний шлях до `backend/var/catalog.sqlite`, незалежно від папки запуску. PHP не завантажує `.env` автоматично: змінні задаються у середовищі процесу. Наприклад, перед `composer serve` у PowerShell:

```powershell
$env:CORS_ORIGIN = 'http://localhost:5173'
```

Для production-збірки з папки `frontend/`:

```sh
npm run build
npm run preview
```

Результат збірки зберігається у `frontend/dist/`. Автоматичну публікацію на GitHub Pages вимкнено. Vite використовує кореневий шлях `/`; PHP API потребує середовища з PHP та доступом до бази даних.

## Перевірки

У `backend/` виконати `composer test` (або `./composer.ps1 test` у PowerShell). Тест створює власну тимчасову базу, запускає PHP-сервери на вільних локальних портах і перевіряє JSON-контракт, категорії, захист від SQL-ін'єкції, CORS, зображення, помилки та повторний seed. Після завершення сервери й тимчасові файли прибираються; робоча база не змінюється. Попередньо запускати `composer serve` для тестів не потрібно.

У `frontend/` виконати `npm test` для API-сервісу та `npm run build` для перевірки production-збірки.

## Структура проєкту

```text
frontend/   # Vue-застосунок, Vite-конфігурація та npm-залежності
backend/    # PHP API, SQLite-схема, seed, фотографії товарів та HTTP-тести
docs/       # контракт API, скриншоти й матеріали проєкту
AGENTS.md   # правила роботи та цільова архітектура
```

Код розділений на фронтенд і бекенд за [контрактом API](docs/api.md). Шлях запиту: Vue -> API-сервіс -> Router -> Controller -> Repository -> PDO -> SQLite. SQL знаходиться в репозиторії, HTTP-відповіді та CORS формує `Response`.

Каталог зберігається у `backend/var/catalog.sqlite`, схема — у `backend/db/schema.sql`, початкові 18 товарів — у `backend/db/seed.json`. База та `vendor/` не комітяться. Кошик записується в локальне сховище браузера під ключем `kava-kolo-cart`; ID товарів з попередньої версії збережено.

Фотографії товарів знаходяться в `backend/public/images/products/` і завантажуються з origin API. Логотип, hero, стилі й резервне зображення залишаються у `frontend/src/assets`. Розміри у стилях задано через `rem`, `em`, `%`, `vw`, `vh` та `fr`; розмір шрифту браузера не перевизначається.

На планшетах кошик розміщується під каталогом. На вузьких телефонах картки відображаються в одну колонку, на ширших мобільних екранах і планшетах — у дві. На великих екранах каталог має три колонки та кошик збоку.

Форма оформлення є навчальною: перевіряє контактні дані, показує повідомлення та очищає кошик без надсилання даних на сервер.
