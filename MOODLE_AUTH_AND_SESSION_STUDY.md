# دراسة معمارية شاملة: مسارات المصادقة، إدارة الجلسات، ونموذج الدخول السلس (SSO) في Moodle 5.x

---

## فهرس المحتويات
1. [الخريطة الذهنية الشاملة للنظام (Mental Map)](#1-الخريطة-الذهنية-الشاملة-للنظام-mental-map)
2. [التشريح المعماري لمسار المصادقة (Authentication Architecture)](#2-التشريح-المعماري-لمسار-المصادقة-authentication-architecture)
   - [مخطط تسلسلي لمسار المصادقة القياسي](#مخطط-تسلسلي-لمسار-المصادقة-القياسي)
   - [مراحل معالجة الطلب في login/index.php](#مراحل-معالجة-الطلب-في-loginindexphp)
   - [محرك الفحص authenticate_user_login](#محرك-الفحص-authenticate_user_login)
   - [آلية التثبيت complete_user_login](#آلية-التثبيت-complete_user_login)
3. [معمارية تخزين وإدارة الجلسات (Session Management & Storage)](#3-معمارية-تخزين-وإدارة-الجلسات-session-management--storage)
   - [مخطط هيكلية محركات التخزين والقفل](#مخطط-هيكلية-محركات-التخزين-والقفل)
   - [مخطط دورة حياة الجلسة (Session Lifecycle)](#مخطط-دورة-حياة-الجلسة-session-lifecycle)
   - [تشريح محرك الملفات الافتراضي (File Handler)](#تشريح-محرك-الملفات-الافتراضي-file-handler)
   - [تشريح محرك قاعدة البيانات (Database Handler) وجدول mdl_sessions](#تشريح-محرك-قاعدة-البيانات-database-handler-وجدول-mdl_sessions)
   - [ضوابط الأمان وحماية الكوكيز](#ضوابط-الأمان-وحماية-الكوكيز)
4. [دراسة وتحليل تجربة tool_mobile ومحدودياتها](#4-دراسة-وتحليل-تجربة-tool_mobile-ومحدودياتها)
5. [المقترح المعماري للتكامل مع النظام الخارجي (SSO & Token Handoff Architecture)](#5-المقترح-المعماري-للتكامل-مع-النظام-الخارجي-sso--token-handoff-architecture)
   - [تحليل التحدي التقني وسياسات المتصفحات](#تحليل-التحدي-التقني-وسياسات-المتصفحات)
   - [المخطط التسلسلي للحل المقترح (One-Time Token Handshake)](#المخطط-التسلسلي-للحل-المقترح-one-time-token-handshake)
   - [مخطط شجرة القرار الأمني والتحقق](#مخطط-شجرة-القرار-الأمني-والتحقق)
6. [حزمة الأكواد الجاهزة للتطبيق المباشر (Implementation Blueprint)](#6-حزمة-الأكواد-الجاهزة-للتطبيق-المباشر-implementation-blueprint)
   - [أ. ملف نقطة العبور وتثبيت الجلسة (login.php)](#أ-ملف-نقطة-العبور-وتثبيت-الجلسة-loginphp)
   - [ب. واجهة الـ API الآمنة لإصدار التوكن (api.php)](#ب-واجهة-الـ-api-الآمنة-لإصدار-التوكن-apiphp)
   - [ج. ملف تعريف الإضافة (version.php)](#ج-ملف-تعريف-الإضافة-versionphp)
   - [د. كود استدعاء وتوجيه العميل من النظام الخارجي (PHP Client)](#د-كود-استدعاء-وتوجيه-العميل-من-النظام-الخارجي-php-client)
7. [توصيات الأداء والإنتاجية (Production Best Practices)](#7-توصيات-الأداء-والإنتاجية-production-best-practices)

---

## 1. الخريطة الذهنية الشاملة للنظام (Mental Map)

توضح هذه الخريطة المفاهيمية العلاقات بين منظومة المصادقة، وطبقات الجلسات، ومحركات التخزين، ومعمارية الربط الخارجي المقترحة:

```mermaid
flowchart TD
    Root["منظومة المصادقة والجلسات في Moodle 5.x"]

    %% فرع المصادقة
    Root --> AuthBranch["1. مسار المصادقة (Authentication)"]
    AuthBranch --> A1["نقطة البداية: login/index.php"]
    A1 --> A2["التحقق من CSRF عبر logintoken"]
    A2 --> A3["استدعاء authenticate_user_login"]
    A3 --> A4["سلسلة الإضافات: manual / ldap / oauth2"]
    A4 --> A5["فحص الحظر والتعليق ومحاولات التخمين"]
    A5 --> A6["تثبيت الهوية: complete_user_login"]
    A6 --> A7["تجديد المعرف: session_regenerate_id"]
    A6 --> A8["تسجيل الأحداث وإشعارات تغيير الـ IP"]

    %% فرع الجلسات
    Root --> SessionBranch["2. إدارة الجلسات (Session Management)"]
    SessionBranch --> S1["المدير المركزي: core session manager"]
    S1 --> S2["محركات التخزين (Storage Handlers)"]
    S2 --> S2A["محرك الملفات (File) <br> moodledata/sessions/sess_..."]
    S2 --> S2B["محرك قاعدة البيانات (Database) <br> جدول mdl_sessions"]
    S2 --> S2C["محرك الذاكرة الموزعة (Redis / Memcached)"]
    S1 --> S3["آلية القفل التزامني (Session Locking)"]
    S3 --> S3A["قفل حصري بالملفات عبر flock"]
    S3 --> S3B["قفل DB advisory / Redis lock"]
    S1 --> S4["أمان ملفات تعريف الارتباط"]
    S4 --> S4A["كوكي MoodleSession"]
    S4 --> S4B["HttpOnly + Secure + SameSite: Lax"]
    S4 --> S4C["فحص تطابق الـ IP: tracksessionip"]

    %% فرع التحديات
    Root --> ChallengesBranch["3. معوقات الربط المباشر للخادم الخارجي"]
    ChallengesBranch --> C1["حجب الكوكيز عبر النطاقات (Third-Party Cookies Block)"]
    ChallengesBranch --> C2["فشل المطابقة في حال اختلاف IP الخادم عن المتصفح"]
    ChallengesBranch --> C3["قيود أداة tool_mobile: حظر المديرين وشرط 6 دقائق"]

    %% فرع المقترح
    Root --> SolutionBranch["4. المقترح المعماري المعتمد (Token Handoff)"]
    SolutionBranch --> Sol1["استدعاء خلفي مشفر: Server-to-Server API"]
    Sol1 --> Sol2["التحقق من بيانات الدخول username/password"]
    Sol2 --> Sol3["إنشاء توكن لمرة واحدة عبر create_user_key"]
    Sol3 --> Sol4["صلاحية قصيرة TTL = 60s وتخزين في mdl_user_private_key"]
    Sol4 --> Sol5["توجيه المتصفح (Browser 302 Redirect) إلى Moodle"]
    Sol5 --> Sol6["استهلاك التوكن وحرقه فوراً (Delete Key)"]
    Sol6 --> Sol7["إصدار MoodleSession كـ First-Party Cookie أصلي"]
    Sol7 --> Sol8["فتح الصفحة المستهدفة wantsurl للمستخدم مباشرة"]
```

---

## 2. التشريح المعماري لمسار المصادقة (Authentication Architecture)

الملفات المعنية في النظام:
- [login/index.php](file:///c:/laragon/www/moodle/public/login/index.php)
- [lib/moodlelib.php](file:///c:/laragon/www/moodle/public/lib/moodlelib.php)
- [lib/classes/session/manager.php](file:///c:/laragon/www/moodle/public/lib/classes/session/manager.php)

### مخطط تسلسلي لمسار المصادقة القياسي

```mermaid
sequenceDiagram
    autonumber
    actor Browser as متصفح العميل
    participant Login as login/index.php
    participant SessionMgr as \core\session\manager
    participant AuthEngine as authenticate_user_login()
    participant Plugins as Auth Plugins (manual/ldap/...)
    participant Complete as complete_user_login()
    participant Target as الصفحة المستهدفة (Course/Quiz)

    Browser->>Login: إرسال بيانات الدخول (username, password, logintoken)
    Login->>SessionMgr: validate_login_token($logintoken)
    alt رمز CSRF غير مطابق
        SessionMgr-->>Login: رفض الطلب (Invalid Login Token)
        Login-->>Browser: إعادة عرض النموذج مع رسالة خطأ
    else الرمز صحيح
        SessionMgr-->>Login: قبول الرمز
    end

    Login->>AuthEngine: استدعاء التحقق مع اسم المستخدم وكلمة المرور
    AuthEngine->>AuthEngine: جلب سجل المستخدم من mdl_user وفحص الحساب
    AuthEngine->>Plugins: استدعاء user_login($username, $password)
    Plugins-->>AuthEngine: اعتماد كلمة المرور بنجاح (true)
    AuthEngine-->>Login: إرجاع كائن المستخدم المكتمل $user

    Login->>Complete: استدعاء complete_user_login($user)
    Complete->>SessionMgr: login_user($user)
    SessionMgr->>SessionMgr: session_regenerate_id(true) [حماية Fixation]
    SessionMgr->>SessionMgr: add_session($user->id) [تسجيل في mdl_sessions]
    Complete->>Complete: فحص تسجيل المقررات enrol_check_plugins()
    Complete->>Complete: إطلاق حدث \core\event\user_loggedin
    Complete->>Complete: تحديث أوقات الدخول وعنوان IP

    Complete-->>Login: اكتمال تجهيز الجلسة
    Login-->>Browser: ترويسة Set-Cookie: MoodleSession=... مع كود 302 Redirect
    Browser->>Target: الانتقال إلى الصفحة المستهدفة مصحوباً بالكوكي
    Target-->>Browser: عرض الصفحة بصلاحيات المستخدم كاملة
```

### مراحل معالجة الطلب في `login/index.php`
1. **استخراج الرموز والمعايير**:
   - استقبال معيار `logintoken` المضمن في النموذج المخفي.
   - التحقق من خلال `\core\session\manager::validate_login_token($logintoken)`. في حال تطابقه، يُحذف الرمز مباشرة من الجلسة لمنع استخدامه مرتين.
2. **تنفيذ خطافات الصفحة (Page Hooks)**:
   - تشغيل `process_loginpage_hooks()`، مما يسمح لإضافات الدخول الموحد (مثل SAML أو OAuth2) بالتقاط الجلسة وتوجيهها قبل عرض النموذج.

### محرك الفحص `authenticate_user_login`
يقع في السطر [3795 من moodlelib.php](file:///c:/laragon/www/moodle/public/lib/moodlelib.php#L3795):
- **التحقق من البريد أو الاسم**: يدعم النظام البحث بالبريد إن كان خيار `$CFG->authloginviaemail` مفعلاً.
- **الحماية من هجمات القوة الغاشمة (Brute Force Protection)**:
  - التحقق من جدول الأقفال وحساب عدد المحاولات الفاشلة لكل حساب أو IP.
  - إطلاق حدث `\core\event\user_login_failed` عند أي فشل.
- **تفويض التحقق إلى الإضافة المسؤولة**:
  - فحص حقل `auth` للمستخدم في جدول `mdl_user` (افتراضياً `manual`).
  - تشغيل دالة التشفير والمقارنة الخاصة بالإضافة.

### آلية التثبيت `complete_user_login`
تقع في السطر [4074 من moodlelib.php](file:///c:/laragon/www/moodle/public/lib/moodlelib.php#L4074):
- **حماية تثبيت الجلسة (Session Fixation Prevention)**: يتم تدمير معرف الجلسة القديم وتوليد معرف جديد عبر `session_regenerate_id(true)`.
- **تسجيل الجلسة**: ربط معرف الجلسة بالـ `userid` وعنوان الـ `IP` في جدول `mdl_sessions`.
- **التهيئة البيئية**:
  - تحميل التفضيلات الشخصية `check_user_preferences_loaded()`.
  - تحديث تواريخ آخر وصول للموقع `update_user_login_times()`.
  - جدولة إشعار الأمان في حال الدخول من جهاز أو عنوان IP جديد لم يسبق استخدامه.

---

## 3. معمارية تخزين وإدارة الجلسات (Session Management & Storage)

تتولى الفئة [core\session\manager](file:///c:/laragon/www/moodle/public/lib/classes/session/manager.php) إدارة دورة حياة الجلسات بالكامل.

### مخطط هيكلية محركات التخزين والقفل

```mermaid
flowchart LR
    ClientReq["طلب العميل (Browser Request)"] --> CookieParse["استخراج الكوكي: MoodleSession"]
    CookieParse --> Mgr["\core\session\manager"]

    Mgr --> CheckSec["فحص الأمان (check_security)"]
    CheckSec --> ValidateIP{"tracksessionip مفعّل؟"}
    ValidateIP -- "نعم والـ IP مختلف" --> Terminate["إنهاء الجلسة فوراً (Session Terminated)"]
    ValidateIP -- "لا أو الـ IP مطابق" --> HandlerRouter{"نوع المحرك المختار في config.php"}

    HandlerRouter -- "افتراضي (File)" --> FileHandler["\core\session\file"]
    FileHandler --> DiskFile["C:/laragon/www/moodledata/sessions/sess_..."]
    DiskFile --> Flock["قفل نظام التشغيل: flock()"]

    HandlerRouter -- "قاعدة البيانات ($CFG->dbsessions)" --> DBHandler["\core\session\database"]
    DBHandler --> Table["جدول: mdl_sessions"]
    Table --> DBLock["أقفال قاعدة البيانات: GET_LOCK()"]

    HandlerRouter -- "عالي الأداء (Redis)" --> RedisHandler["\core\session\redis"]
    RedisHandler --> RedisCluster["خادم Redis RAM"]
    RedisCluster --> Redlock["أقفال الذاكرة السريعة: Redis Lock"]
```

### مخطط دورة حياة الجلسة (Session Lifecycle)

```mermaid
stateDiagram-v2
    [*] --> Unauthenticated: وصول زائر جديد (بدون كوكي)
    Unauthenticated --> GuestSession: تهيئة جلسة فارغة ومؤقتة (Guest / Empty User)

    GuestSession --> ActiveUserSession: نجاح المصادقة واستدعاء complete_user_login()
    note right of ActiveUserSession
      - توليد معرف جديد session_regenerate_id
      - حفظ بيانات $USER في الجلسة
      - تخزين السجل في mdl_sessions
    end note

    ActiveUserSession --> ActiveUserSession: تصفح مستمر (تحديث timemodified)

    ActiveUserSession --> LockedState: بدء تنفيذ صفحة PHP (طلب قفل الكتابة)
    LockedState --> ActiveUserSession: انتهاء السكريبت أو استدعاء write_close()

    ActiveUserSession --> Terminated: تسجيل الخروج اليدوي (require_logout)
    ActiveUserSession --> Expired: انقضاء المهلة ($CFG->sessiontimeout = 7200s)

    Expired --> Purged: تشغيل كرون النظافة \core\task\session_cleanup_task
    Terminated --> Purged: إتلاف الملف وحذف السجل من mdl_sessions
    Purged --> [*]
```

### تشريح محرك الملفات الافتراضي (File Handler)
الملف المعني: [lib/classes/session/file.php](file:///c:/laragon/www/moodle/public/lib/classes/session/file.php)
- **مسار التخزين**: `$CFG->dataroot/sessions/` (في بيئتك: `C:\laragon\www\moodledata\sessions`).
- **تسمية الملف**: `sess_<sid>` حيث `<sid>` هو المعرف العشوائي المكون للجلسة.
- **طبيعة البيانات**: نصية مسلسلة (`PHP Serialized Data`) تحتوي على تفاصيل `$USER` ومصفوفة `$SESSION`.
- **سلوك القفل الحصري (Flock)**:
  - عند فتح أي صفحة تتطلب جلسة قابلة للكتابة، يقوم PHP بوضع قفل حصري `flock(LOCK_EX)` على الملف.
  - أي طلب آخر من نفس المتصفح يتجمد في وضع الانتظار حتى ينتهي الطلب الأول من معالجة السكريبت وتفريغ الذاكرة للقرص.

### تشريح محرك قاعدة البيانات (Database Handler) وجدول `mdl_sessions`
الملف المعني: [lib/classes/session/database.php](file:///c:/laragon/www/moodle/public/lib/classes/session/database.php)

هيكلية جدول `mdl_sessions` في قاعدة البيانات:
| اسم الحقل | النوع | الوصف الفني |
| :--- | :--- | :--- |
| `id` | INT(10) PK | المعرف التسلسلي للجلسة |
| `state` | INT(10) | حالة الجلسة (0 تعني جلسة قياسية نشطة) |
| `sid` | VARCHAR(128) | معرّف الجلسة المطابق للكوكي (مفهرس فريد UNIQUE) |
| `userid` | INT(10) FK | معرّف المستخدم المالك للجلسة في جدول `mdl_user` |
| `sessdata` | LONGTEXT | بيانات الجلسة مشفرة بنظام Base64 (في حال تفعيل dbsessions) |
| `timecreated` | INT(10) | الطابع الزمني لإنشاء الجلسة لأول مرة |
| `timemodified`| INT(10) | الطابع الزمني لآخر طلب أجرته الجلسة |
| `firstip` | VARCHAR(45) | عنوان IP الأصلي الذي بدأت منه الجلسة |
| `lastip` | VARCHAR(45) | عنوان IP المستخدم في آخر طلب |

### ضوابط الأمان وحماية الكوكيز
1. **خصائص الكوكي `MoodleSession`**:
   - `HttpOnly`: يمنع قراءة الكوكي بواسطة أي كود جافاسكريبت لحمايته من ثغرات XSS.
   - `Secure`: يفرض نقل الكوكي عبر قنوات HTTPS المشفرة فقط.
   - `SameSite: Lax`: يمنع إرسال الكوكي مع الطلبات العابرة للنطاقات (Cross-Site Requests) كالحماية من هجمات CSRF، ولكنه يسمح بإرساله عند انتقال المستخدم المباشر عبر الروابط (Top-level Navigation).
2. **فحص عنوان IP المخصص (`$CFG->tracksessionip`)**:
   - يتم التحقق منه في الدالة `\core\session\manager::check_security()`.
   - في حال رصد تغيير في عنوان العميل بين الطلبات، تُنهى الجلسة فوراً لمنع سرقة الجلسة (Session Hijacking).

---

## 4. دراسة وتحليل تجربة `tool_mobile` ومحدودياتها

تحتوي نواة مودل على إضافة مخصصة لدخول تطبيق الهاتف عبر المتصفح: [admin/tool/mobile/autologin.php](file:///c:/laragon/www/moodle/public/admin/tool/mobile/autologin.php).

بعد فحص الكود المصدري في [admin/tool/mobile/classes/external.php](file:///c:/laragon/www/moodle/public/admin/tool/mobile/classes/external.php) و [api.php](file:///c:/laragon/www/moodle/public/admin/tool/mobile/classes/api.php)، تبيّن أن استخدام هذه الأداة للأنظمة الخارجية **غير عملي** للأسباب الجوهرية التالية:
1. **التحقق الصارم من متصفح تطبيق المودل**:
   تتحقق الدالة في السطر 316:
   ```php
   if (!\core_useragent::is_moodle_app()) {
       throw new moodle_exception('apprequired', 'tool_mobile');
   }
   ```
   مما يؤدي لرفض أي متصفح عادي (Chrome, Edge, Safari).
2. **الحظر القطعي لحسابات المديرين (Site Admins)**:
   ```php
   if (has_capability('moodle/site:config', ...) || is_siteadmin($userid)) {
       throw new moodle_exception('autologinnotallowedtoadmins', 'tool_mobile');
   }
   ```
3. **تقييد المعدل الزمني (Rate Limiting)**:
   تفرض الأداة فترة انتظار لا تقل عن **6 دقائق كاملة** بين كل طلب توليد مفتاح دخول للمستخدم نفسه (`autologinmintimebetweenreq`).

> **النتيجة**: الاعتماد المباشر على `tool_mobile` للربط مع نظام خارجي عام يؤدي لمشاكل تشغيلية، والحل الأمثل هو بناء نقطة نهاية مخصصة (Custom SSO Endpoint) تحاكي نفس المبدأ الأمني دون هذه القيود.

---

## 5. المقترح المعماري للتكامل مع النظام الخارجي (SSO & Token Handoff Architecture)

### تحليل التحدي التقني وسياسات المتصفحات
* **لماذا لا يستطيع النظام الخارجي إرسال الكوكي مباشرة؟**
  إذا كان نظامك على `https://app.company.com` ومودل على `https://lms.company.com` (أو نطاقين مختلفين تماماً)، تمنع سياسات حماية الخصوصية في المتصفحات الحديثة (مثل Safari ITP و Google Chrome Privacy Sandbox) زراعة كوكيز تابعة لمودل من خادم النظام الخارجي (Third-Party Cookies).
* **الحل الحتمي**:
  يجب أن يقوم **متصفح العميل نفسه** بالانتقال إلى نطاق مودل مستخدماً توكن أمان مؤقت، لكي يصدر مودل الكوكي كـ **First-Party Cookie أصلي** ومقبول بنسبة 100%.

### المخطط التسلسلي للحل المقترح (One-Time Token Handshake)

```mermaid
sequenceDiagram
    autonumber
    actor User as متصفح المستخدم
    participant ExtSystem as النظام الخارجي (Backend)
    participant MoodleAPI as واجهة مودل (local_sso/api.php)
    participant MoodleSSO as نقطة العبور (local_sso/login.php)
    participant MoodleTarget as الصفحة المستهدفة (Course Page)

    User->>ExtSystem: تسجيل الدخول في النظام الخارجي (أو طلب فتح مقرر)
    Note over ExtSystem,MoodleAPI: قناة خلفية آمنة خادم-إلى-خادم (Server-to-Server)
    ExtSystem->>MoodleAPI: استدعاء آمن (POST) مصحوباً بـ (username, password, secret_key, wantsurl)
    MoodleAPI->>MoodleAPI: التحقق من سر الواجهة API Secret
    MoodleAPI->>MoodleAPI: التحقق من بيانات الدخول عبر authenticate_user_login()
    alt البيانات غير صحيحة
        MoodleAPI-->>ExtSystem: إرجاع خطأ 401 (Invalid Credentials)
        ExtSystem-->>User: إظهار رسالة خطأ الدخول
    else البيانات صحيحة
        MoodleAPI->>MoodleAPI: توليد توكن مؤقت عبر create_user_key() صالح لمدة 60 ثانية
        MoodleAPI-->>ExtSystem: إرجاع JSON برابط الدخول: { success: true, login_url: "https://moodle.../login.php?token=xyz" }
    end

    Note over ExtSystem,User: تحويل متصفح العميل
    ExtSystem-->>User: إعادة توجيه فورية (HTTP 302 Redirect) إلى login_url
    User->>MoodleSSO: طلب صفحة local/sso/login.php?token=xyz (عبر متصفح المستخدم مباشرة)
    MoodleSSO->>MoodleSSO: مطابقة التوكن عبر validate_user_key()
    MoodleSSO->>MoodleSSO: حذف التوكن فوراً delete_user_key() لمنع إعادة الاستخدام
    MoodleSSO->>MoodleSSO: استدعاء complete_user_login($user)
    MoodleSSO-->>User: إرسال ترويسة Set-Cookie: MoodleSession=... (First-Party Cookie موثوق)
    MoodleSSO-->>User: إعادة توجيه 302 Redirect إلى wantsurl (رابط المقرر المطلوب)
    User->>MoodleTarget: تحميل صفحة المقرر بالكامل داخل الجلسة النشطة
    MoodleTarget-->>User: عرض محتوى المقرر للمستخدم دون طلب أي دخول يدوي
```

### مخطط شجرة القرار الأمني والتحقق

```mermaid
flowchart TD
    Start["استقبال التوكن في login.php"] --> ValidateParam{"هل التوكن موجود وذو تنسيق صحيح؟"}
    ValidateParam -- "لا" --> Err1["رمي استثناء: Invalid Parameter"]
    ValidateParam -- "نعم" --> CheckDB{"فحص جدول mdl_user_private_key"}

    CheckDB -- "غير موجود" --> Err2["رمي استثناء: Invalid Token"]
    CheckDB -- "موجود" --> CheckExpiry{"هل تجاوز وقت الصلاحية؟ (validuntil < time)"}

    CheckExpiry -- "نعم" --> Err3["رمي استثناء: Expired Token"]
    CheckExpiry -- "لا" --> BurnToken["إتلاف التوكن فوراً delete_user_key"]

    BurnToken --> CheckUser{"فحص حالة حساب المستخدم"}
    CheckUser -- "معلق / محذوف / غير مفعل" --> Err4["منع الدخول: User Inactive / Suspended"]
    CheckUser -- "نشط ومتاح" --> CreateSession["بدء الجلسة: complete_user_login"]

    CreateSession --> IssueCookie["إصدار كوكي MoodleSession للمتصفح"]
    IssueCookie --> RedirectWants["توجيه المتصفح إلى الصفحة المستهدفة wantsurl"]
```

---

## 6. حزمة الأكواد الجاهزة للتطبيق المباشر (Implementation Blueprint)

لإنشاء هذا الحل بأعلى معايير مودل وبدون تعديل الكود الأساسي (Core Files)، ننشئ إضافة محلية خفيفة في المسار:
`c:\laragon\www\moodle\public\local\sso\`

### أ. ملف نقطة العبور وتثبيت الجلسة (`login.php`)
المسار: `c:\laragon\www\moodle\public\local\sso\login.php`

```php
<?php
// This file is part of local_sso for Moodle - Seamless SSO Integration
require_once(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/moodlelib.php');

// 1. استقبال المعايير
$token = required_param('token', PARAM_ALPHANUM);
$wantsurl = optional_param('wantsurl', $CFG->wwwroot . '/', PARAM_LOCALURL);

// 2. التحقق من التوكن وصلاحيته الزمنية من جدول user_private_key
try {
    $key = validate_user_key($token, 'local_sso', null);
} catch (\moodle_exception $e) {
    print_error('invalidkey', 'error');
}

// 3. إتلاف التوكن فوراً لمنع هجمات إعادة التشغيل (Replay Attacks)
delete_user_key('local_sso', $key->userid);

// 4. التحقق من أمان حساب المستخدم وجاهزيته
$user = core_user::get_user($key->userid, '*', MUST_EXIST);
core_user::require_active_user($user, true, true);

// 5. جلب بيانات المستخدم الكاملة وإتمام عملية تسجيل الدخول الرسمية
if (!$user = get_complete_user_data('id', $user->id)) {
    print_error('cannotfinduser', 'error');
}

// 6. تثبيت الجلسة، توليد معرف جديد وإصدار كوكيز المتصفح
complete_user_login($user);
\core\session\manager::apply_concurrent_login_limit($user->id, session_id());

// 7. توجيه المتصفح مباشرة إلى الصفحة المستهدفة
redirect($wantsurl);
```

### ب. واجهة الـ API الآمنة لإصدار التوكن (`api.php`)
المسار: `c:\laragon\www\moodle\public\local\sso\api.php`

```php
<?php
// This file is part of local_sso - Server-to-Server Token Minting API
define('AJAX_SCRIPT', true);
define('NO_MOODLE_COOKIES', true);

require_once(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/moodlelib.php');

header('Content-Type: application/json; charset=utf-8');

// 1. حماية سرية الاتصال بين الخوادم (Shared Secret Authentication)
$sharedsecret = 'SET_A_VERY_STRONG_SECRET_KEY_HERE_123456';
$providedsecret = $_SERVER['HTTP_X_SSO_SECRET'] ?? '';

if (!hash_equals($sharedsecret, $providedsecret)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Unauthorized: Invalid SSO Secret']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Method Not Allowed. POST is required']);
    exit;
}

$username = required_param('username', PARAM_USERNAME);
$password = required_param('password', PARAM_RAW);
$wantsurl = optional_param('wantsurl', $CFG->wwwroot . '/', PARAM_RAW);

// 2. التحقق من بيانات الدخول ضد منظومة مصادقة مودل
$failurereason = null;
$user = authenticate_user_login($username, $password, false, $failurereason, false);

if (!$user) {
    http_response_code(401);
    echo json_encode([
        'success' => false,
        'error' => 'Authentication failed: Invalid credentials',
        'code' => $failurereason
    ]);
    exit;
}

// 3. التحقق من عدم تعليق المستخدم أو حظره
try {
    core_user::require_active_user($user, true, true);
} catch (\Exception $e) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'User account is not active']);
    exit;
}

// 4. حذف أي مفاتيح قديمة وإنشاء توكن مؤقت لمدة 60 ثانية فقط
delete_user_key('local_sso', $user->id);
$validuntil = time() + 60; // صلاحية دقيقة واحدة
$token = create_user_key('local_sso', $user->id, null, null, $validuntil);

// 5. بناء رابط الدخول الكامل المخصص لمتصفح المستخدم
$loginurl = new moodle_url('/local/sso/login.php', [
    'token' => $token,
    'wantsurl' => $wantsurl
]);

echo json_encode([
    'success' => true,
    'login_url' => $loginurl->out(false),
    'expires_in' => 60
]);
```

### ج. ملف تعريف الإضافة (`version.php`)
المسار: `c:\laragon\www\moodle\public\local\sso\version.php`

```php
<?php
defined('MOODLE_INTERNAL') || die();

$plugin->component = 'local_sso';
$plugin->version   = 2026111800;
$plugin->requires  = 2022112800;
$plugin->maturity  = MATURITY_STABLE;
```

### د. كود استدعاء وتوجيه العميل من النظام الخارجي (PHP Client)
يُوضع هذا الجزء في النظام الخارجي لتسجيل دخول الطالب وتمريره تلقائياً إلى صفحة المودل:

```php
<?php
// كود يعمل على خادم النظام الخارجي عند طلب المستخدم الانتقال للمودل

$moodleApiEndpoint = 'http://moodle.test/local/sso/api.php';
$ssoSecret         = 'SET_A_VERY_STRONG_SECRET_KEY_HERE_123456';

// اسم المستخدم وكلمة المرور الخاصة بالمستخدم المسجل
$username = 'student_username';
$password = 'student_password';

// الصفحة التي نريد فتحها مباشرة في مودل للمستخدم (مثل مقرر رقم 2)
$targetPage = '/course/view.php?id=2';

// 1. طلب التوكن من مودل عبر اتصال خلفي آمن
$ch = curl_init($moodleApiEndpoint);
curl_setopt_array($ch, [
    CURLOPT_POST           => true,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER     => [
        'X-SSO-SECRET: ' . $ssoSecret
    ],
    CURLOPT_POSTFIELDS     => [
        'username' => $username,
        'password' => $password,
        'wantsurl' => $targetPage
    ],
    CURLOPT_TIMEOUT        => 10
]);

$response = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

$result = json_decode($response, true);

if ($httpCode === 200 && !empty($result['success'])) {
    // 2. توجيه متصفح العميل إلى الرابط المولد لفتح الجلسة وإكمال الإجراء
    header('Location: ' . $result['login_url']);
    exit;
} else {
    // فشل التحقق في مودل
    $error = $result['error'] ?? 'فشل الاتصال بخادم Moodle';
    die("خطأ في المصادقة مع نظام Moodle: " . htmlspecialchars($error));
}
```

---

## 7. توصيات الأداء والإنتاجية (Production Best Practices)

1. **الترقية لمحرك Redis في بيئات التحميل العالي**:
   عند زيادة عدد المستخدمين المتزامنين، يتسبب محرك الملفات الافتراضي `\core\session\file` في اختناق القرص الصلب بسبب قفل الملفات المتكرر (`flock`). يُنصح بضبط خادم Redis في `config.php`:
   ```php
   $CFG->session_handler_class = '\core\session\redis';
   $CFG->session_redis_host = '127.0.0.1';
   $CFG->session_redis_port = 6379;
   $CFG->session_redis_database = 0;
   $CFG->session_redis_acquire_lock_timeout = 120;
   $CFG->session_redis_lock_expire = 7200;
   ```
2. **إلزامية تشفير الاتصال (Strict HTTPS)**:
   في بيئات الإنتاج، يجب تشغيل النظام بالكامل عبر `https://` وتفعيل `$CFG->cookiesecure = true;` لضمان عدم اعتراض التوكن أو كوكيز الجلسة أثناء التوجيه.
3. **أمان الـ IP والشبكات المتغيرة**:
   إذا كان المستخدمون يدخلون عبر شبكات الهواتف المحمولة (4G/5G) حيث يتغير عنوان الـ IP باستمرار، يُفضل إبقاء خيار `$CFG->tracksessionip = false;` (وهو الوضع الافتراضي في Moodle) لتجنب انقطاع جلسات المستخدمين المفاجئ.
4. **تفعيل مراقبة الجلسات المنتهية**:
   التأكد من تشغيل مجدول المهام الخاص بمودل (`cron.php`) كل دقيقة بانتظام، لضمان قيام المهمة `\core\task\session_cleanup_task` بحذف الجلسات المتروكة وتطهير جدول `mdl_sessions` وملفات مجلد `moodledata/sessions`.
