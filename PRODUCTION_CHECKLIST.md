# 🏭 មគ្គុទ្ទេសក៍ត្រៀមដាក់ប្រើប្រាស់ពិតប្រាកដ (Real Product Checklist — ScanIn)

ឯកសារនេះប្រមូលផ្ដុំគ្រប់ចំណុចសំខាន់ៗដែលប្រព័ន្ធ **ScanIn** ត្រូវការនៅពេលឈានពីដំណាក់កាល **សាកល្បង (Testing)** ទៅជា **ផលិតផលពិតប្រាកដ (Real Production Product)** សម្រាប់សាលារៀន ឬសាកលវិទ្យាល័យដែលមានសិស្សរាប់រយ ឬរាប់ពាន់នាក់។

---

## ១. Android / iOS Release Signing & Package Name (សំខាន់បំផុតសម្រាប់ Mobile)

បច្ចុប្បន្នក្នុង `scan_in/android/app/build.gradle.kts` នៅប្រើ `applicationId = "com.example.scan_in"` និង `signingConfig = debug` សម្រាប់តេស្ត។ មុនបង្ហោះផ្លូវការលើ Play Store / ឱ្យសាលាប្រើពិត ត្រូវធ្វើ ៤ យ៉ាង៖

1. **ប្ដូរ `applicationId` (Package Name) ផ្លូវការ៖**
   - ហាមប្រើ `com.example.*` លើ Google Play Store (Google នឹងបដិសេធភ្លាម)។
   - ប្ដូរទៅជាឈ្មោះផ្លូវការរបស់សាលា/ក្រុមហ៊ុន ឧ. `kh.edu.yourschool.scanin` (រួចបង្កើត App ថ្មីក្នុង Firebase Console ដើម្បីទាញយក `google-services.json` ថ្មីឱ្យត្រូវ Package Name)។
2. **បង្កើត Android Release Keystore (`.jks`)៖**
   - បង្កើតសោរចុះហត្ថលេខា App ដោយប្រើ `keytool -genkey -v -keystore upload-keystore.jks ...` ហើយភ្ជាប់ក្នុង `key.properties` និង `build.gradle.kts`។
   - ⚠️ **រក្សាទុក File `.jks` និង Password ឱ្យមានសុវត្ថិភាពបំផុត** (បើបាត់ អ្នកមិនអាច Update Version ថ្មីលើ Google Play Store បានទៀតទេ!)។
3. **Build ជា App Bundle (`.aab`) សម្រាប់ Play Store៖**
   ```powershell
   flutter build appbundle --release --dart-define=API_URL=https://api.yourschool.edu.kh
   ```
4. **បង្កើន Version រាល់ពេល Update ថ្មី៖**
   - ក្នុង `pubspec.yaml` បង្កើនពី `1.0.0+1` ➔ `1.0.1+2` ➔ `1.1.0+3`។

---

## ២. សុវត្ថិភាព Server, API & Performance (Hardening)

1. **ប្រើ Production Web Server (Nginx + PHP-FPM / FrankenPHP) ជំនួស `php artisan serve`៖**
   - `php artisan serve` ដំណើរការល្អសម្រាប់សាកល្បង ១០–៥០ នាក់ ប៉ុន្តែពេលសិស្ស **៥០០–២,០០០ នាក់ស្កេន QR ព្រមគ្នាម៉ោង ៧:០០ ព្រឹក** ត្រូវប្រើ **Nginx + PHP-FPM** (ឬ FrankenPHP / Laravel Octane) ដើម្បីទប់ទល់សំណើរាប់រយក្នុង ១ វិនាទីដោយមិនគាំង។
2. **កំណត់ CORS ឱ្យតឹងរ៉ឹង (`config/cors.php`)៖**
   - ជំនួសឱ្យ `'allowed_origins' => ['*']` ត្រូវកំណត់អនុញ្ញាតតែ Domain Web Admin ពិតរបស់អ្នក (ឧ. `https://admin.yourschool.edu.kh`)។
3. **បន្ថែម API Rate Limiting (ការពារ Brute-Force / Spam)៖**
   - កំណត់កម្រិតលើ `/api/login` (ឧ. មិនលើស ៥ ដងក្នុង ១ នាទីក្នុង ១ IP) ដើម្បីការពារ Hacker សាកទាយ Password។
4. **សុវត្ថិភាព `.env` លើ Server៖**
   - `APP_ENV=production`
   - `APP_DEBUG=false`
   - ប្រើ Database User ដាច់ដោយឡែក (`scanin_app` មិនមែន `root`) ដែលមានសិទ្ធិត្រឹម `scan_in.*` ប៉ុណ្ណោះ។

---

## ៣. ការរក្សាទុករូបភាពអចិន្ត្រៃយ៍ (Persistent File Storage — សំខាន់ខ្លាំងលើ Cloud!)

⚠️ **ចំណុចដែលអ្នកថ្មីតែងជួបបញ្ហាលើ Railway / Render៖**
- លើ Cloud Container រាល់ពេលអ្នក Deploy កូដថ្មី Hard Disk ខាងក្នុង Container ត្រូវបាន Reset ថ្មី! ដូច្នេះរូបថត Profile (`storage/app/public/avatars`) និងរូបឯកសារសុំច្បាប់ (`leave_attachments`) ដែលផ្ទុកលើ Disk Container នឹង **បាត់អស់ពេល Redeploy**!
- **ដំណោះស្រាយសម្រាប់ផលិតផលពិត (រើស ១ ក្នុង ២)៖**
  1. **ប្រើ Cloud Object Storage (ណែនាំបំផុត)៖** ភ្ជាប់ **Cloudflare R2** (ឥតគិតថ្លៃដល់ 10GB) ឬ **AWS S3** ជាមួយ Laravel Storage ➔ រូបភាពរក្សាទុកអចិន្ត្រៃយ៍ និង Load លឿនទូទាំងពិភពលោក។
  2. **ឬភ្ជាប់ Railway Persistent Volume** ទៅកាន់ `/app/storage/app/public`។

---

## ៤. Queue Worker & Cron Scheduler (ស្វ័យប្រវត្តិកម្មពេលសិស្សច្រើន)

1. **Laravel Scheduler (Cron Job)៖**
   - រត់ `php artisan schedule:run` រៀងរាល់ ១–៥ នាទី ដើម្បីឱ្យ `attendance:mark-absent` កត់អវត្តមានស្វ័យប្រវត្តិ និងផ្ញើការព្រមានអវត្តមាន ≥ ៥ ដង ទោះគ្មាននរណាបើក App ក៏ដោយ។
2. **Queue Worker សម្រាប់ Push Notification៖**
   - ពេល Admin ផ្ញើសេចក្តីជូនដំណឹងទៅសិស្ស **១,០០០ នាក់ព្រមគ្នា** បើផ្ញើផ្ទាល់ក្នុង Request វានឹងយូរ/Timeout។
   - ក្នុងផលិតផលពិត ត្រូវដាក់ `FcmService::sendToTokens(...)` ចូល **Laravel Queue Job** (`php artisan queue:work`) ដើម្បីឱ្យផ្ទាំង Admin ឆ្លើយតបភ្លាមក្នុង 0.2 វិនាទី ហើយ Server ផ្ញើ Push នៅពីក្រោយឆាក។

---

## ៥. Backup Database ប្រចាំថ្ងៃ (Automated Daily Backup — 3-2-1 Rule)

- រត់ `mysqldump --single-transaction` + `gzip` ស្វ័យប្រវត្តិរៀងរាល់ម៉ោង **២:០០ ទៀបភ្លឺ**។
- ផ្ញើ File `.sql.gz` ចេញទៅកន្លែងផ្សេង (Google Drive / Cloudflare R2 / AWS S3) និងរក្សាទុក **៣០ ថ្ងៃចុងក្រោយ**។
- សាកល្បង **Restore** យ៉ាងតិច ១ ខែម្ដង ដើម្បីប្រាកដថា File Backup ប្រើការបានពិតមែន។

---

## ៦. Monitoring & Uptime Alerts (តាមដានសុខភាព Server ២៤ ម៉ោង)

1. **Uptime Monitoring (ឥតគិតថ្លៃ)៖**
   - ប្រើ **UptimeRobot** ឬ **BetterStack** ឱ្យឆែក `https://api.yourschool.edu.kh/up` រៀងរាល់ ៥ នាទី។ បើ Server រលត់ វានឹងផ្ញើសារប្រាប់អ្នកតាម **Telegram / Email ភ្លាមៗ** មុនពេលគ្រូ/សិស្សរាយការណ៍!
2. **Error Tracking (Sentry — ឥតគិតថ្លៃ)៖**
   - ភ្ជាប់ **Sentry** ទាំងលើ Laravel Backend និង Flutter App ដើម្បីដឹងភ្លាមៗពេលមាន Crash ឬ Bug លើទូរស័ព្ទសិស្ស។

---

## ៧. គោលការណ៍ឯកជនភាព & App Store Compliance (Legal & Trust)

Google Play Store និង Apple App Store **តម្រូវជាចាំបាច់** នូវ **Privacy Policy URL** (ទំព័រ Web ១) ព្រោះ ScanIn សុំសិទ្ធិ៖
- 📷 **Camera** ៖ ប្រើសម្រាប់ស្កេន QR Code វត្តមាន និងថតរូបឯកសារសុំច្បាប់។
- 📍 **GPS Location** ៖ ប្រើតែ **ពេលសិស្សចុចស្កេនវត្តមានប៉ុណ្ណោះ** ដើម្បីផ្ទៀងផ្ទាត់ថានៅក្នុងបរិវេណសាលា (មិនតាមដានទីតាំងសិស្សនៅពីក្រោយឆាកឡើយ)។
- 🔐 **Face ID / Biometrics** ៖ ប្រើប្រព័ន្ធសុវត្ថិភាពរបស់ទូរស័ព្ទផ្ទាល់ (មិនរក្សាទុកទិន្នន័យស្កេនម្រាមដៃ/មុខលើ Server ឡើយ)។

---

## ៨. មុខងារបន្ថែមដែលសាលាពិតតែងត្រូវការ (Post-Launch Roadmap)

- **ភ្លេចពាក្យសម្ងាត់ (Forgot Password តាម Email/OTP)៖** កាត់បន្ថយបន្ទុក Admin កុំឱ្យសិស្សមកសុំ Reset Password ដោយដៃរាល់ថ្ងៃ។
- **បំបែក Staging vs Production៖** មាន Server សាកល្បង ១ (Staging) សម្រាប់តេស្តមុខងារថ្មីៗមុននឹង Update ចូល Server សាលាពិត (Production)។
- **iOS Push Notifications (APNs)៖** បើសិស្សប្រើ iPhone ច្រើន ត្រូវការ Apple Developer Account (\$99/ឆ្នាំ) និង APNs Key ដើម្បីឱ្យ iPhone លោត Notification ពេលបិទ App។
- **Custom Domain ផ្លូវការរបស់សាលា៖** ឧ. `admin.yourschool.edu.kh` (Firebase Hosting) និង `api.yourschool.edu.kh` (Backend Server)។
