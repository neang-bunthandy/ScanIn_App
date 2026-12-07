
# ច្បាប់ការងារ & សម្អាត Project (FFCF Cleanup & Basic Coding Style)

## គោលការណ៍មុនពេលចាប់ផ្ដើមមុខងារថ្មី (Explain Before Coding)
- រាល់ពេលចាប់ផ្ដើមបង្កើតមុខងារថ្មីៗ **ត្រូវតែពន្យល់ជាភាសាខ្មែរសាមញ្ញងាយយល់ជាមុនសិន** (មុខងារនោះជាអ្វី? ជួយអ្វីខ្លះ? មានប្រយោជន៍អ្វី? ដំណើរការពីណាទៅណា?) ហើយរង់ចាំការយល់ព្រម មុននឹងចាប់ផ្ដើមសរសេរកូដ។

## គោលការណ៍សរសេរកូដ (Beginner / Basic Friendly Coding Style)
- សរសេរកូដដោយប្រើ **Logic សាមញ្ញងាយយល់ (Beginner / Basic)**៖ ប្រើ `if / else`, `for` loop ធម្មតា, ឈ្មោះអថេរច្បាស់លាស់។
- កាត់បន្ថយការប្រើកូដកម្រិតខ្ពស់ដែលពិបាកមើលសម្រាប់ Beginner (ដូចជា Nested Ternary ច្រើនជាន់, `switch` expression ស្មុគស្មាញ, ឬ Dart null-aware map element `'k': ?v`)។

---

នៅពេលណាអ្នកប្រើប្រាស់និយាយថា **«សម្រាក»** ត្រូវតែអនុវត្ត **FFCF (`File, Folder, Code, Function`)** និងការងារទាំងនេះជាចាំបាច់មុននឹងបិទបញ្ចប់៖

1. **ពិនិត្យសុខភាព Project ទាំង ៣ ផ្នែក (`FFCF` Audit)**
   - `scan_in_backend`: Run `php artisan test` ឱ្យជាប់ ១០០%។
   - `scan_in_admin`: Run `flutter analyze` ឱ្យគ្មាន Error/Warning។
   - `scan_in`: Run `flutter analyze` ឱ្យគ្មាន Error/Warning។

2. **ពិនិត្យ & លុបកូដ/Function/មុខងារចាស់ៗដែលមិនប្រើ (Dead Code, Unused Functions & Unused Features)**
   - ស្វែងរក Unused imports, unused variables, unused functions/methods (ទាំង `private` និង `public`/`static` ដែល `flutter analyze` មិនចាប់), unused classes, ឬមុខងារចាស់ៗដែលបានប្ដូរចេញ។
   - ផ្ទៀងផ្ទាត់ការហៅប្រើ Function នីមួយៗក្នុង Codebase (`grep`/`Select-String`) មុននឹងលុប។
   - លុបកូដ និង Function មិនប្រើចេញពី Project ទាំងអស់ មិនត្រូវទុកចោលឡើយ។

3. **ពិនិត្យ & លុប File / Folder ចាស់ៗដែលមិនប្រើ**
   - ពិនិត្យ Root និង Subfolders នៃ `scan_in_backend`, `scan_in_admin`, `scan_in` រក File ឬ Folder សាកល្បង / Backup / បណ្ដោះអាសន្ន ដែលមិនបានប្រើក្នុងផលិតកម្ម។
   - បើត្រូវលុបចោលបាន គឺលុបចោលភ្លាម (លើកលែង File កំណត់សំខាន់ៗដូចជា `.env`, `google-services.json`, `firebase_credentials.json`)។

4. **ពិនិត្យ & សម្អាត Data Test ក្នុង Database**
   - ពិនិត្យតារាងសំខាន់ៗ (ឧ. `announcements`, `announcement_reads`, ថ្នាក់សាកល្បង, វត្តមានតេស្ត, គណនីតេស្តដែលបង្កើតសម្រាប់តេស្ត)។
   - សម្អាតទិន្នន័យតេស្តចេញវិញ កុំឱ្យសល់ក្នុង Database ប្រើប្រាស់ពិត។

5. **កត់ត្រាឯកសារ (`NOTEBOOK.md`, `README.md`, `DATABASE_SCHEMA.txt`)**
   - កត់ត្រាអ្វីដែលបានធ្វើ/កែសម្រួលចូលក្នុង **`NOTEBOOK.md`**។
   - អាប់ដេត **`README.md`** ប្រសិនបើមានជំហាន ឬតម្រូវការថ្មីសម្រាប់ដំណើរការកម្មវិធី។
   - ប្រសិនបើមានការកែប្រែ ឬបង្កើត Database / Table / Column ថ្មី ត្រូវសរសេរអាប់ដេតចូលក្នុង **`DATABASE_SCHEMA.txt`** ជាចាំបាច់។

6. **Commit & Push ឡើង GitHub (`Push to GitHub`)**
   - ពិនិត្យ `git status` ឱ្យច្បាស់ថា File សម្ងាត់ (`.env`, `firebase_credentials.json`) មិនត្រូវបាន Commit ចូល GitHub ឡើយ។
   - `git add`, `git commit` ជាមួយសារច្បាស់លាស់ និង `git push` ឡើង GitHub។


