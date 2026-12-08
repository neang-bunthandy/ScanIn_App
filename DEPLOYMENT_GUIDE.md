# 🚀 មគ្គុទ្ទេសក៍ Deploy ប្រព័ន្ធ ScanIn ឡើង Cloud ពិតប្រាកដ (Railway + Firebase Hosting)

ឯកសារនេះសរសេរឡើងជាភាសាខ្មែរងាយយល់ ដោយពន្យល់ **គ្រប់ជំហាន** និង **គ្រប់ Command** ដែលយើងបានអនុវត្តជាក់ស្ដែង ដើម្បីបង្ហោះប្រព័ន្ធ **ScanIn** ឱ្យប្រើប្រាស់ Online ២៤ ម៉ោងជាមួយ Domain HTTPS ពិត។

---

## 🌐 ទិដ្ឋភាពទូទៅនៃប្រព័ន្ធលើ Cloud

```text
📱 Mobile App (APK) ─────────────┐
                                 ├──► 🔒 HTTPS ──► ⚙️ Backend API (Laravel on Railway) ──► 🗄️ MySQL (Railway)
🖥️ Web Admin (Firebase Hosting) ─┘                  https://scaninapp-production.up.railway.app
   https://scanin-app-notification.web.app
```

| ផ្នែក | បង្ហោះនៅលើ | Link ពិត (Example ពីការ Deploy របស់យើង) | តួនាទី |
| :--- | :--- | :--- | :--- |
| **Backend + MySQL** | **Railway.app** | `https://scaninapp-production.up.railway.app` | រក្សាទុកទិន្នន័យ MySQL និងដំណើរការ API |
| **Web Admin** | **Firebase Hosting** | `https://scanin-app-notification.web.app` | ផ្ទាំងគ្រប់គ្រងសម្រាប់ Admin / គ្រូ |
| **Mobile App** | **Android APK** | `app-release.apk` | កម្មវិធីស្កេន QR / Face ID លើទូរស័ព្ទ |

---

## ផ្នែកទី ១៖ រៀបចំកូដ និង Push ឡើង GitHub

មុនពេល Railway អាចទាញកូដទៅបង្ហោះបាន កូដចុងក្រោយត្រូវតែនៅលើ GitHub ជាមុនសិន។

```powershell
cd C:\Flutter_Project\Scan_In_App
git push origin main
```

**ពន្យល់ Command៖**
- `cd C:\Flutter_Project\Scan_In_App` ៖ ប្ដូរទីតាំង Terminal ចូលទៅកាន់ Folder ដើមនៃគម្រោង។
- `git push origin main` ៖ ផ្ញើកូដដែលបាន Commit ពីកុំព្យូទ័ររបស់យើង (`main`) ឡើងទៅកាន់ GitHub (`origin`)។
- **ចំណាំ៖** File សម្ងាត់ដូចជា `.env` និង `firebase_credentials.json` ត្រូវបានការពារដោយ `.gitignore` មិនឱ្យផ្ញើឡើង GitHub ឡើយ។

---

## ផ្នែកទី ២៖ បង្ហោះ Backend + MySQL លើ Railway (`scan_in_backend`)

### ជំហាន ២.១ — ភ្ជាប់ GitHub និងកំណត់ `Root Directory`
1. ចូល `railway.app` ➔ **New Project** ➔ **Deploy from GitHub Repo** ➔ រើស `ScanIn_App` ➔ ចុច **`Deploy Repo`**។
2. ក្នុង Service **`ScanIn_App`** ➔ ចូល Tab **`Settings`** ➔ ត្រង់ **`Root Directory`** វាយពាក្យ **`scan_in_backend`**។
   - **ហេតុអ្វី?** ព្រោះ Repo `ScanIn_App` មាន ៣ Folders (`scan_in`, `scan_in_admin`, `scan_in_backend`)។ បើមិនប្រាប់ថា `scan_in_backend` ទេ Railway មិនដឹងត្រូវ Build មួយណាឡើយ!
3. Railway នឹងអាន File **`scan_in_backend/Procfile`** ដោយស្វ័យប្រវត្តិ៖
   ```text
   web: php artisan migrate --force && (php artisan storage:link || true) && php artisan serve --host=0.0.0.0 --port=${PORT:-8000}
   ```
   - `php artisan migrate --force` ៖ បង្កើត/អាប់ដេត Tables ក្នុង MySQL ស្វ័យប្រវត្តិរាល់ពេល Deploy។
   - `php artisan storage:link` ៖ ភ្ជាប់ Folder រូបភាព Profile និងឯកសារសុំច្បាប់ឱ្យបើកមើលបាន។
   - `php artisan serve --host=0.0.0.0 --port=${PORT:-8000}` ៖ បើក Server Laravel ទទួលភ្ញៀវពីអ៊ីនធឺណិតតាម Port ដែល Railway ផ្ដល់ឱ្យ (`8080`)។

### ជំហាន ២.២ — បន្ថែម MySQL និងកំណត់ Variables
1. ចុច Mouse ស្តាំលើផ្ទៃទទេក្នុង Project ➔ **`Database`** ➔ **`Add MySQL`**។
2. ចូល **`ScanIn_App`** ➔ Tab **`Variables`** ➔ **`Raw Editor`** ហើយដាក់ Variables៖
   ```env
   APP_NAME=ScanIn
   APP_ENV=production
   APP_DEBUG=false
   APP_TIMEZONE=Asia/Phnom_Penh
   APP_KEY=base64:... (យកពី scan_in_backend/.env លើកុំព្យូទ័រអ្នក)
   DB_CONNECTION=mysql
   DB_HOST=${{MySQL.MYSQLHOST}}
   DB_PORT=${{MySQL.MYSQLPORT}}
   DB_DATABASE=${{MySQL.MYSQLDATABASE}}
   DB_USERNAME=${{MySQL.MYSQLUSER}}
   DB_PASSWORD=${{MySQL.MYSQLPASSWORD}}
   SESSION_DRIVER=database
   CACHE_STORE=database
   QUEUE_CONNECTION=database
   ```
   **ពន្យល់ Variables សំខាន់ៗ៖**
   - `APP_ENV=production` & `APP_DEBUG=false` ៖ បិទសារ Error កូដលម្អិតកុំឱ្យអ្នកខាងក្រៅឃើញព័ត៌មានសម្ងាត់។
   - `APP_KEY` ៖ សោរសម្ងាត់សម្រាប់ Encrypt Password និង Token។
   - `${{MySQL.MYSQLHOST}}` ... ៖ ជាអថេរពិសេសរបស់ Railway ដែលទាញ Address, User, Password ពី MySQL ដោយស្វ័យប្រវត្តិ។

### ជំហាន ២.៣ — បង្កើត Domain HTTPS (`Generate Domain`)
1. ចូល **`Settings`** ➔ **`Networking`** ➔ **`Generate Domain`** ➔ វាយ Port **`8080`** ➔ ចុច **`Generate Domain`**។
2. ចុច **`Deploy`** (`Apply changes`) នៅខាងលើ ➔ រង់ចាំឡើងពណ៌បៃតង **`Online`**។
3. ឧទាហរណ៍ Link ដែលបានមក៖ `https://scaninapp-production.up.railway.app`
   - បើក `https://scaninapp-production.up.railway.app/up` ក្នុង Browser បើឃើញ **`Application up`** គឺជោគជ័យ ១០០%!

### ជំហាន ២.៤ — បង្កើត Master Admin ចូល MySQL លើ Cloud
ដោយសារ Database លើ Cloud ទើបបង្កើតថ្មី (ទទេស្អាត) យើងត្រូវចូលទៅបង្កើតគណនី Master Admin ដំបូងតាម Railway CLI៖

```powershell
# ១. ដំឡើងកម្មវិធី Railway CLI លើកុំព្យូទ័រ (ធ្វើតែម្ដងគត់)
npm install -g @railway/cli

# ២. ចូលគណនី Railway (បើក Browser ឱ្យចុច Confirm)
railway login

# ៣. ភ្ជាប់ Folder ក្នុងកុំព្យូទ័រទៅកាន់ Project លើ Railway
cd C:\Flutter_Project\Scan_In_App\scan_in_backend
railway link
# -> រើស workspace -> រើស project (ឧ. spirited-acceptance)
# -> រើស environment (production) -> រើស service (ScanIn_App)

# ៤. បង្កើត SSH Key សម្រាប់ចូល Server Railway (ធ្វើតែម្ដងគត់ ចុច Enter ៣ ដង)
ssh-keygen -t ed25519

# ៥. បញ្ជាឱ្យ Server Railway រត់ Command បង្កើត Master Admin
railway ssh php artisan make:admin
# -> វាយ y ដើម្បីចុះឈ្មោះ SSH Key -> វាយ yes ដើម្បីយល់ព្រមភ្ជាប់ Server
# -> បំពេញឈ្មោះ, អ៊ីមែល (ឧ. masteradmin@scanin.edu.kh), និងពាក្យសម្ងាត់
```

**ពន្យល់ Command នីមួយៗ៖**
- `npm install -g @railway/cli` ៖ ដំឡើង Command Line Tool របស់ Railway (`-g` មានន័យថាប្រើបានគ្រប់ Folder)។
- `railway link` ៖ ចង Folder `scan_in_backend` ទៅនឹង Service `ScanIn_App` លើ Cloud។
- `ssh-keygen -t ed25519` ៖ បង្កើតសោរសុវត្ថិភាព SSH (ដូចសោរផ្ទះ) ដើម្បីបញ្ជា Server Railway ពីចម្ងាយដោយសុវត្ថិភាព។
- `railway ssh <command>` ៖ បញ្ជូន Command ទៅរត់ **នៅខាងក្នុង Server Railway ផ្ទាល់** ដូច្នេះ `php artisan make:admin` នឹងសរសេរគណនី Admin ចូល MySQL លើ Cloud ដោយផ្ទាល់។

> **របៀបបង្កើត Master Admin ថ្មីបន្ថែមពេលក្រោយ៖**
> ប្រព័ន្ធការពារមិនឱ្យបង្កើត Master Admin តាម Web UI ទេ (បង្កើតបានតែតាម CLI/SSH ម្ចាស់ Server ប៉ុណ្ណោះ)។ បើចង់បង្កើត Master Admin ទី ២ ឬទី ៣ (ដោយប្រើ Email ថ្មី)៖
> - **លើ Cloud (Railway):** `cd C:\Flutter_Project\Scan_In_App\scan_in_backend` រួច Run `railway ssh php artisan make:admin` *(មិនបាច់ធ្វើ `railway link` ឬ `ssh-keygen` ម្ដងទៀតទេ!)*
> - **លើកុំព្យូទ័រផ្ទាល់ (Local):** `cd C:\Flutter_Project\Scan_In_App\scan_in_backend` រួច Run `php artisan make:admin`

---

## ផ្នែកទី ៣៖ Build & Deploy Web Admin ឡើង Firebase Hosting (`scan_in_admin`)

```powershell
# ១. ចូល Folder Web Admin
cd C:\Flutter_Project\Scan_In_App\scan_in_admin

# ២. Build កូដ Flutter Web ទៅជា HTML/JS សម្រាប់ផលិតកម្ម ដោយភ្ជាប់ Link Backend ពិត
flutter build web --release --dart-define=API_URL=https://scaninapp-production.up.railway.app

# ៣. ដំឡើង Firebase CLI (ធ្វើតែម្ដងគត់)
npm install -g firebase-tools

# ៤. Login ចូល Google Account ដែលមាន Firebase Project
firebase login

# ៥. ភ្ជាប់ Folder នេះទៅកាន់ Firebase Project (ឧ. scanin-app-notification, alias: default)
firebase use --add

# ៦. បង្ហោះ File ក្នុង build/web ឡើង Firebase Hosting
firebase deploy --only hosting
```

**ពន្យល់ Command & File នីមួយៗ៖**
- `flutter build web --release` ៖ បម្លែងកូដ Dart/Flutter ទៅជា File Web លឿន និងតូច (ដាក់ក្នុង `build/web/`)។
- `--dart-define=API_URL=https://scaninapp-production.up.railway.app` ៖ បញ្ជូន Link Backend ពិតចូលទៅក្នុង `ApiConfig.envApiUrl` ដោយមិនបាច់កែកូដ `127.0.0.1` សម្រាប់តេស្តលើកុំព្យូទ័រឡើយ។
- `scan_in_admin/firebase.json` ៖ ប្រាប់ Firebase ឱ្យយក Folder `build/web` មកបង្ហោះ និងបញ្ជូនគ្រប់ URL ទៅ `index.html` (SPA Rewrite)។
- លទ្ធផលចុងក្រោយ៖ **`https://scanin-app-notification.web.app`** (ចូល Login ដោយ `masteradmin@scanin.edu.kh` បានភ្លាម!)។

---

## ផ្នែកទី ៤៖ Build APK ដាក់ទូរស័ព្ទ Android ពិត (`scan_in`)

```powershell
cd C:\Flutter_Project\Scan_In_App\scan_in
flutter build apk --release --dart-define=API_URL=https://scaninapp-production.up.railway.app
```

**ពន្យល់ Command៖**
- `flutter build apk --release` ៖ បង្កើត File ដំឡើង Android (`.apk`) សម្រាប់ប្រើប្រាស់ពិត (ដើរលឿនជាង Debug mode)។
- `--dart-define=API_URL=...` ៖ ឱ្យ App ទូរស័ព្ទភ្ជាប់ទៅកាន់ Server Railway តាមអ៊ីនធឺណិត 4G/Wi-Fi ដោយស្វ័យប្រវត្តិ។
- **ទីតាំង File APK៖** `C:\Flutter_Project\Scan_In_App\scan_in\build\app\outputs\flutter-apk\app-release.apk`។

---

## ផ្នែកទី ៥៖ របៀប Update កូដថ្មីពេលថ្ងៃក្រោយ (How to Re-Deploy)

រាល់ពេលអ្នកកែប្រែកូដថ្មី ហើយចង់ឱ្យ Server លើ Cloud អាប់ដេតតាម៖
1. **បើកែ Backend (`scan_in_backend`)៖**
   ```powershell
   cd C:\Flutter_Project\Scan_In_App
   git add -A
   git commit -m "update backend"
   git push origin main
   ```
   *(Railway នឹងទាញកូដ និង Deploy ថ្មីដោយស្វ័យប្រវត្តិ!)*
2. **បើកែ Web Admin (`scan_in_admin`)៖**
   ```powershell
   cd C:\Flutter_Project\Scan_In_App\scan_in_admin
   flutter build web --release --dart-define=API_URL=https://scaninapp-production.up.railway.app
   firebase deploy --only hosting
   ```
3. **បើកែ Mobile App (`scan_in`)៖**
   ```powershell
   cd C:\Flutter_Project\Scan_In_App\scan_in
   flutter build apk --release --dart-define=API_URL=https://scaninapp-production.up.railway.app
   ```

---

## ផ្នែកទី ៦៖ កត់ចំណាំសំខាន់សម្រាប់ APK Update & GitHub Releases

1. **ដំឡើង Version ក្នុង `scan_in/pubspec.yaml` មុន Build APK ថ្មី៖**
   - កែបន្ទាត់ `version: 1.0.0+1` ➔ **`version: 1.1.0+2`** (លេខខាងក្រោយ `+` គឺ Android `versionCode` ត្រូវធំជាងជំនាន់មុនជានិច្ច) ដើម្បីឱ្យទូរស័ព្ទសិស្សដំឡើង Update ជាន់លើ App ចាស់បានដោយមិនបាច់លុបចោល។
2. **បង្ហោះឡើង GitHub Releases (មិនច្រឡំជំនាន់គ្នា)៖**
   - ប្ដូរឈ្មោះ `scan_in/build/app/outputs/flutter-apk/app-release.apk` ទៅជា **`ScanIn.apk`**។
   - ចូល GitHub ➔ **Releases** (ខាងស្ដាំ) ➔ **Draft a new release** ➔ បង្កើត Tag ថ្មី (ឧ. `v1.1.0`) ➔ Attach **`ScanIn.apk`** ➔ **Publish release**។
   - GitHub បែងចែក File តាម Tag នីមួយៗដាច់ដោយឡែក (`v1.0.0`, `v1.1.0`...) ឯប៊ូតុងទាញយកលើ Web Admin (`releases/latest/download/ScanIn.apk`) នឹងបញ្ជូនទៅ **Release ចុងក្រោយគេ** ដោយស្វ័យប្រវត្តិ។
