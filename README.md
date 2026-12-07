# 🚀 ប្រព័ន្ធគ្រប់គ្រងវត្តមានសិស្សឆ្លាតវៃ (ScanIn Attendance System)

កម្មវិធីកត់ត្រាវត្តមានសិស្សស្វ័យប្រវត្តិតាមរយៈ **Dynamic QR Code**, **GPS Geofencing** និង **Face ID Check-In** ដែលមានសុវត្ថិភាព និងសុក្រឹតភាពខ្ពស់ ភ្ជាប់ដោយផ្ទាល់ទៅកាន់ MySQL Database តាមរយៈ Laravel RESTful API។

---

## 📁 រចនាសម្ព័ន្ធគម្រោង (Project Architecture)

* **`scan_in/`** ៖ កម្មវិធីទូរស័ព្ទដៃ (Flutter Mobile App សម្រាប់ Android & iOS)
  * **សិស្ស (Student) ៖** ស្កេន Dynamic QR Code ឬប្រើ **Face ID Check-In** (ផ្ទៀងផ្ទាត់ទីតាំង GPS ក្នុងបរិវេណសាលា + Single Device Binding), មើលកាលវិភាគ, ពិនិត្យប្រវត្តិវត្តមាន, Upload រូបថត Profile និងប្តូរពាក្យសម្ងាត់។
  * **គ្រូបង្រៀន (Lecturer) ៖** ពិនិត្យថ្នាក់ដែលបានចាត់តាំង, បញ្ចាំង Fullscreen QR Code, កែប្រែវត្តមានសិស្សដោយដៃ (`Present`, `Late`, `Absent`, `Reset`) និង Upload រូបថត Profile។
* **`scan_in_admin/`** ៖ ផ្ទាំងគ្រប់គ្រងរដ្ឋបាលលើកុំព្យូទ័រ (Flutter for Web)
  * **Master Admin (Rector) ៖** គ្រប់គ្រង Sub-Admin, គ្រូ, សិស្ស, ថ្នាក់រៀន, កំណត់ទីតាំង GPS សាលា, ទាញយក Template Excel (`.xlsx`) & Import សិស្សផ្ទាល់ (មានពិនិត្យឈ្មោះស្ទួន), បញ្ចាំង **Projector QR Mode (Live Auto-Refresh 3s)**, Export របាយការណ៍ **Excel / Print PDF** និងមើលស្ថិតិសិស្សទូទាំងសាលា។
  * **Sub-Admin (Academic Affairs) ៖** គ្រប់គ្រងគ្រូ, សិស្ស, ថ្នាក់រៀន, វត្តមាន និងរបាយការណ៍។
  * **Lecturer (Web) ៖** គ្រប់គ្រងថ្នាក់រៀនរបស់ខ្លួនឯង បញ្ចាំង Projector QR និងកែប្រែ/Export វត្តមានសិស្ស។
* **`scan_in_backend/`** ៖ ម៉ាស៊ីនបម្រើការ API (Laravel 12 RESTful API + MySQL)
  * ផ្ទៀងផ្ទាត់សិទ្ធិដោយ Laravel Sanctum Bearer Token និង Strict Role Guard Middleware។

---

## 🔐 គោលការណ៍គណនីប្រព័ន្ធ (Clean Production Architecture)

ប្រព័ន្ធនេះប្រើទម្រង់ **Clean Production Database** (គ្មានទិន្នន័យគំរូ Fake/Demo ក្នុង Seeder ឡើយ)៖

| តួនាទី (Role) | របៀបបង្កើតគណនី | ឧបករណ៍ដែលត្រូវប្រើ | សម្គាល់ |
| :--- | :--- | :--- | :--- |
| **👑 Master Admin** | បង្កើតតាម Terminal (`php artisan make:admin`) | **Web Admin (`scan_in_admin`)** | ជ្រើសរើសផ្ទាំង **"សាកលវិទ្យាធិការ"** (សម្រាប់ Web Admin ប៉ុណ្ណោះ) |
| **🛡️ Sub-Admin** | Master Admin បង្កើតក្នុង Web Admin | **Web Admin (`scan_in_admin`)** | ជ្រើសរើសផ្ទាំង **"គ្រូ / បុគ្គលិក"** |
| **👤 គ្រូបង្រៀន (Lecturer)** | Admin / Sub-Admin បង្កើតក្នុង Web Admin | **Mobile App & Web** | ជ្រើសរើស Role **"គ្រូ / បុគ្គលិក"** |
| **🎓 សិស្ស (Student)** | Admin បង្កើត ឬ Import Excel (`.xlsx`/`.csv`) | **Mobile App (`scan_in`)** | ជ្រើសរើស Role **"សិស្ស"** (មិនអាចចូល Web Admin បានទេ) |

---

## 🛠️ របៀបដំឡើងលើកុំព្យូទ័រថ្មី (New Machine Setup Guide)

នៅពេលទាញយក Code ពី GitHub មកដំឡើងលើកុំព្យូទ័រថ្មី (GitHub ផ្ទេរតែ Code មិនផ្ទេរ MySQL Data និង File `.env` ទេ) សូមអនុវត្តតាមជំហានខាងក្រោម៖

### ១. បង្កើត Database ក្នុង MySQL (phpMyAdmin)
1. បើក **XAMPP Control Panel** រួចចុច Start **Apache** និង **MySQL**។
2. ចូលទៅកាន់ `http://localhost/phpmyadmin` ➔ ចុច **`New`** ➔ បង្កើត Database ឈ្មោះ **`scan_in`** (Collation: `utf8mb4_unicode_ci`)។

### ២. កំណត់ File `.env` របស់ Laravel Backend
ចូលទៅក្នុងថត `scan_in_backend/` រួច Copy File `.env.example` ទៅជា `.env` (ឬបើក `.env` ដែលមានស្រាប់) ហើយកែត្រង់ផ្នែក Database ពី `sqlite` មក `mysql` ដូចខាងក្រោម៖
```env
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=scan_in
DB_USERNAME=root
DB_PASSWORD=
```

### ៣. Run Command ដំឡើង Database និង Master Admin
បើក Terminal ក្នុង `scan_in_backend` រួចវាយ Command ទាំង ៥ ខាងក្រោមតាមលំដាប់៖
```bash
composer install
php artisan key:generate
php artisan config:clear
php artisan migrate
php artisan make:admin
php artisan storage:link
```

**តួនាទីនៃ Command នីមួយៗ ៖**
* `php artisan key:generate` ៖ បង្កើតសោរសម្ងាត់ (`APP_KEY`) ក្នុង `.env` សម្រាប់ Encrypt ទិន្នន័យសុវត្ថិភាព និង Token។
* `php artisan config:clear` ៖ លុប Cache ចាស់ៗដើម្បីឱ្យ Laravel អានការកំណត់ MySQL ថ្មីពី `.env` ភ្លាមៗ។
* `php artisan migrate` ៖ បង្កើត Tables ទាំងអស់ (`users`, `classes`, `attendances`, `campus_settings`, `announcements`, `announcement_reads`, `personal_access_tokens`...) ចូលក្នុង MySQL `scan_in` ដោយស្វ័យប្រវត្តិ។
* `php artisan make:admin` ៖ បើក Form ក្នុង Terminal ដើម្បីបង្កើតគណនី **Master Admin** ដំបូងគេបង្អស់សម្រាប់ Login ចូល Web Admin។
* `php artisan storage:link` ៖ បង្កើតផ្លូវតភ្ជាប់ពី `public/storage` ទៅ `storage/app/public` ដើម្បីឱ្យរូបថត Profile (`avatars`) អាចបង្ហាញបានត្រឹមត្រូវ។

### ៤. កំណត់ Firebase Push Notification (FCM - សម្រាប់ Android & Backend)
1. ដាក់ File `google-services.json` (ពី Firebase Console) ចូលក្នុង `scan_in/android/app/google-services.json`។
2. ដាក់ File Service Account JSON ចូលក្នុង `scan_in_backend/storage/app/firebase_credentials.json` (File នេះត្រូវបាន Ignore ក្នុង `.gitignore` ដើម្បីសុវត្ថិភាព)។

---

## ▶️ របៀបបើកដំណើរការប្រព័ន្ធ (Run All Apps)

### ១. បើកដំណើរការ Backend API (`scan_in_backend`)
```bash
cd scan_in_backend
php artisan serve --host=0.0.0.0 --port=8000
```
> API Base URL: `http://localhost:8000/api`

### ២. បើកដំណើរការ Admin Web Portal (`scan_in_admin`)
```bash
cd scan_in_admin
flutter pub get
flutter run -d chrome
```

### ៣. បើកដំណើរការ Mobile App (`scan_in`)
```bash
cd scan_in
flutter pub get
flutter run
```

---

## 🌐 របៀបភ្ជាប់ Server IP គ្រប់ឧបករណ៍ (Emulator, ទូរស័ព្ទពិត & Web)

នៅលើទំព័រ Login របស់ Mobile App (`scan_in`) មានរូប Icon **`⚙️` / `🌐` (កំណត់ Server IP)** សម្រាប់ចុចប្តូរ IP ដោយមិនបាច់កែកូដឡើយ។

### តារាងសង្ខេបការជ្រើសរើស IP តាមឧបករណ៍

| ឧបករណ៍តេស្ត | ជម្រើសក្នុងប្រអប់ «កំណត់ Server IP» | ពាក្យបញ្ជា Backend Server | លក្ខខណ្ឌតម្រូវ |
| :--- | :--- | :--- | :--- |
| **🖥️ Web Chrome (`scan_in_admin`)** | ស្វ័យប្រវត្តិ (`127.0.0.1`) | `php artisan serve --host=0.0.0.0 --port=8000` | បើក MySQL ក្នុង XAMPP (Port 3306) |
| **📱 Android Emulator** | **`Emulator (10.0.2.2)`** | `php artisan serve` ឬ `--host=0.0.0.0 --port=8000` | Emulator តភ្ជាប់មក Host PC តាម `10.0.2.2:8000` |
| **📲 ទូរស័ព្ទដៃពិតតាមខ្សែ USB (ណែនាំ)** | **`Localhost (127.0.0.1)`** | `php artisan serve` ឬ `--host=0.0.0.0 --port=8000` | បើក USB Debugging + Run `adb reverse tcp:8000 tcp:8000` |
| **📶 ទូរស័ព្ទដៃពិតតាម Wi-Fi (គ្មានខ្សែ)** | **`Wi-Fi PC`** ឬវាយ IPv4 (ឧ. `192.168.1.25`) | `php artisan serve --host=0.0.0.0 --port=8000` | ទូរស័ព្ទ & កុំព្យូទ័រភ្ជាប់ Wi-Fi តែមួយ + បើក Port 8000 ក្នុង Firewall |

---

### ១. របៀបភ្ជាប់ Android Emulator (ឧ. `10.0.2.2`)
1. បើក Backend៖ `php artisan serve` (ឬ `php artisan serve --host=0.0.0.0 --port=8000`)។
2. ក្នុង Mobile App លើ Emulator ចុច Icon **កំណត់ Server IP** ➔ ចុច **`Emulator (10.0.2.2)`** ➔ **រក្សាទុក**។

---

### ២. របៀបភ្ជាប់ទូរស័ព្ទដៃពិតតាមខ្សែ USB (`adb reverse` — លឿន និងមិនស្ទះ Wi-Fi)
ប្រើវិធីនេះនៅពេលដោតខ្សែ USB ជាមួយកុំព្យូទ័រ (អាចប្រើជាមួយ `php artisan serve` ធម្មតាបានភ្លាមៗ)៖
1. បើក **Developer Options ➔ USB Debugging** នៅលើទូរស័ព្ទ រួចដោតខ្សែ USB ភ្ជាប់កុំព្យូទ័រ (ចុច Allow USB Debugging បើសួរ)។
2. ពិនិត្យលេខសម្គាល់ឧបករណ៍ (Device ID) និងភ្ជាប់ Port `8000` តាម Terminal៖
   ```powershell
   adb devices
   ```
   *(ឧទាហរណ៍ ឃើញបញ្ជីមានទាំង Emulator `emulator-5554` និងទូរស័ព្ទ `DEPZBAHISGSKNNNZ`)*
   - **បើភ្ជាប់តែទូរស័ព្ទ ១ គ្រឿង៖**
     ```powershell
     adb reverse tcp:8000 tcp:8000
     ```
   - **បើបើកទាំង Emulator និងទូរស័ព្ទព្រមគ្នា ត្រូវបញ្ជាក់ `-s <Device_ID>` របស់ទូរស័ព្ទ៖**
     ```powershell
     adb -s DEPZBAHISGSKNNNZ reverse tcp:8000 tcp:8000
     ```
   - ផ្ទៀងផ្ទាត់ថាភ្ជាប់ជោគជ័យ (`tcp:8000 tcp:8000`)៖
     ```powershell
     adb -s DEPZBAHISGSKNNNZ reverse --list
     ```
3. ក្នុង Mobile App លើទូរស័ព្ទ ចុច Icon **កំណត់ Server IP** ➔ ចុច **`Localhost (127.0.0.1)`** ➔ **រក្សាទុក** រួច Login ជាការស្រេច។
   > **ចំណាំ៖** រាល់ពេលដកខ្សែ USB ឬ Restart ទូរស័ព្ទ ត្រូវ Run `adb -s <Device_ID> reverse tcp:8000 tcp:8000` ម្ដងទៀត។

---

### ៣. របៀបភ្ជាប់ទូរស័ព្ទដៃពិតតាម Wi-Fi (មិនបាច់ដោតខ្សែ USB)
1. ភ្ជាប់កុំព្យូទ័រ និងទូរស័ព្ទទៅ **Wi-Fi / Hotspot តែមួយ**។
2. រកមើល IPv4 Address របស់កុំព្យូទ័រក្នុង Terminal៖
   ```powershell
   ipconfig
   ```
   *(មើលត្រង់ `Wireless LAN adapter Wi-Fi` ➔ `IPv4 Address` ឧ. `192.168.1.25` ឬ `192.168.42.165`)*
3. បើក Backend ដោយដាក់ `--host=0.0.0.0` ដាច់ខាត (កុំប្រើ `php artisan serve` ទទេ ព្រោះវាស្ដាប់តែ `127.0.0.1`)៖
   ```powershell
   cd scan_in_backend
   php artisan serve --host=0.0.0.0 --port=8000
   ```
4. ក្នុង Mobile App លើទូរស័ព្ទ ចុច Icon **កំណត់ Server IP** ➔ វាយលេខ **IPv4 របស់កុំព្យូទ័រ** (ឧ. `192.168.1.25`) ➔ **រក្សាទុក**។
   > **បើនៅតែ Login មិនចូលតាម Wi-Fi៖** សូមពិនិត្យ Windows Defender Firewall និងបើក Port `8000` (Inbound TCP Port 8000) ឬប្ដូរ Network Profile នៅលើ Windows ទៅជា **Private Network**។

---

### ៤. របៀប Build សម្រាប់ Cloud Production (HTTPS Domain + Cron)
* **Backend (`scan_in_backend`)៖** កំណត់ `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://api.yourschool.edu.kh` ក្នុង `.env` និងកំណត់ Cron Job លើ Server៖
  ```bash
  * * * * * cd /path/to/scan_in_backend && php artisan schedule:run >> /dev/null 2>&1
  ```
* **Web Admin (`scan_in_admin`) & Mobile (`scan_in`)៖**
  ```powershell
  flutter build web --release --dart-define=API_URL=https://api.yourschool.edu.kh
  flutter build apk --release --dart-define=API_URL=https://api.yourschool.edu.kh
  ```

---

## 📚 ឯកសារយោងបន្ថែម (Documentation)

* 📘 **[NOTEBOOK.md](file:///C:/Flutter_Project/Scan_In_App/NOTEBOOK.md)** ៖ កំណត់ត្រាការងារលម្អិតគ្រប់ដំណាក់កាល និង FFCF Audit History។
* 📄 **[APP_OVERVIEW.txt](file:///C:/Flutter_Project/Scan_In_App/APP_OVERVIEW.txt)** ៖ ទិដ្ឋភាពទូទៅនៃប្រព័ន្ធ គោលបំណងចម្បង ការបែងចែកសិទ្ធិតាម Role និងបញ្ជី Endpoints ទាំងអស់។
* 🗄️ **[DATABASE_SCHEMA.txt](file:///C:/Flutter_Project/Scan_In_App/DATABASE_SCHEMA.txt)** ៖ រចនាសម្ព័ន្ធតារាង Database ទាំង ៩ (`users`, `classes`, `attendances`, `campus_settings`, `announcements`, `announcement_reads`, `leave_requests`, `attendance_audit_logs`, `absence_warnings`)។
* ☁️ **[DEPLOYMENT_GUIDE.md](file:///C:/Flutter_Project/Scan_In_App/DEPLOYMENT_GUIDE.md)** ៖ មគ្គុទ្ទេសក៍ Deploy ឡើង Cloud (Railway + Firebase Hosting + Master Admin CLI)។
* 🛡️ **[PRODUCTION_CHECKLIST.md](file:///C:/Flutter_Project/Scan_In_App/PRODUCTION_CHECKLIST.md)** ៖ បញ្ជីត្រួតពិនិត្យសុវត្ថិភាព Backup និងផលិតកម្មពិតប្រាកដ។
* 🏫 **[JUNIOR_HIGH_SCHOOL_PLAN.txt](file:///C:/Flutter_Project/Scan_In_App/JUNIOR_HIGH_SCHOOL_PLAN.txt)** ៖ ផែនការគំនិតដាច់ដោយឡែកសម្រាប់ការបម្លែងទៅប្រព័ន្ធកម្រិតអនុវិទ្យាល័យ។
* 🧹 **[CLEANUP_RULE.md](file:///C:/Flutter_Project/Scan_In_App/CLEANUP_RULE.md)** ៖ ច្បាប់ត្រួតពិនិត្យ FFCF, សម្អាតកូដ/ទិន្នន័យតេស្ត, អាប់ដេតឯកសារ និង Push ឡើង GitHub។