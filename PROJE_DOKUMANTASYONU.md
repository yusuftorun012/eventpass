# EventPass — Akıllı Etkinlik, Atölye & Kontenjan Rezervasyon Sistemi

**EventPass**, üniversite kulüpleri, eğitim kurumları ve teknoloji topluluklarının atölye ve konferans kayıtlarını **saf PHP 8 + PDO + MySQL/InnoDB** mimarisiyle güvenli, tutarlı ve raporlanabilir biçimde yönetmesini sağlayan bir web uygulamasıdır.

Bu doküman, projenin mimarisini, veritabanı tasarımını, güvenlik katmanlarını, *İnternet Uygulamaları* dersindeki **12 bölümün birebir kod karşılıklarını** ve canlı sunum akışını özetler.

---

## 1. Proje Amacı ve Çözdüğü Problemler

Etkinlik yönetimi Google Form veya Excel gibi araçlarla yapıldığında şu 4 kritik problem ortaya çıkar:

1. **Çifte Kontenjan Satışı (Overbooking) ve Yarım Kayıtlar:** Son koltuğa eşzamanlı kayıt gelmesi veya ödeme sırasında hata oluşması koltuk sayısını bozar. → **InnoDB `START TRANSACTION` + `SELECT ... FOR UPDATE` + `COMMIT / ROLLBACK`** ile çözülür.
2. **Form Yenilemede Mükerrer Bilet ve Web Güvenlik Açıkları:** `F5` ile aynı biletin ikinci kez kesilmesi, SQL Injection, XSS ve CSRF saldırıları. → **PRG (`Post/Redirect/Get`)**, **CSRF Token**, **PDO Prepared Statements**, `ORDER BY` **allow-list** ve `e()` (`htmlspecialchars`) ile çözülür.
3. **Farklı Etkinlik Türlerinin Veri Tutarsızlığı:** Atölyeler (*eğitmen, seviye*) ile konferanslar (*salon adı, sertifika*) farklı kurallara sahiptir. → **PHP 8 OOP Kalıtım** (`WorkshopEvent` / `ConferenceEvent extends Event`) ve kapsüllenmiş `protected` doğrulamalarla çözülür.
4. **Gelir ve Boş Etkinlik/Mekan Körlüğü:** Hangi etkinliğin hedef geliri geçtiği veya hangi etkinliklere hiç kayıt gelmediği görünmez. → **`GROUP BY / HAVING`** ve **`LEFT JOIN ... WHERE ... IS NULL`** raporlarıyla çözülür.

---

## 2. Teknoloji Yığını ve Klasör Mimarisi

| Katman | Teknoloji / Desen | Neden Seçildi? |
| :--- | :--- | :--- |
| **Web Sunucusu** | XAMPP Apache (`.htaccess` koruma) | `config/`, `src/`, `views/`, `sql/` klasörlerine doğrudan tarayıcı erişimini engeller |
| **Backend** | Saf PHP 8 (`declare(strict_types=1);`) | Çerçevesiz, ders müfredatındaki OOP, Exception, Session/Cookie ve PRG mekaniklerini şeffaf gösterir |
| **Veritabanı** | MySQL / MariaDB (`ENGINE=InnoDB`) | ACID Transaction, satır kilitleme (`FOR UPDATE`), `FOREIGN KEY` ve `ON DELETE CASCADE` |
| **Veri Erişimi** | PDO + Repository Deseni (**Composition**) | `ERRMODE_EXCEPTION`, `FETCH_ASSOC`, `EMULATE_PREPARES => false`, `bindValue(PARAM_INT)` |
| **Frontend** | Semantik HTML5 + CSS (Dark/Light Cookie) + Chart.js | Sticky `GET` formları, erişilebilir tablolar ve canlı grafikler |

```text
C:\xampp\htdocs\eventpass\
├── index.php                          # public/index.php yönlendiricisi
├── README.md                          # Hızlı başlangıç ve özet harita
├── PROJE_DOKUMANTASYONU.md            # Bu kapsamlı proje dokümanı
├── test_verify.php                    # Uçtan uca CLI + canlı Apache doğrulama paketi
├── config/
│   ├── .htaccess                      # Require all denied
│   └── database.php                   # MySQL bağlantı ayarları
├── sql/
│   ├── .htaccess                      # Require all denied
│   ├── schema.sql                     # 8 InnoDB tablosu, PK/FK, M:N, DECIMAL, UNSIGNED
│   ├── seed.sql                       # Gerçekçi başlangıç verileri (0 kayıtlı etkinlikler dahil)
│   └── init_db.php                    # PDO ile kurulum + password_hash('demo1234')
├── src/
│   ├── .htaccess                      # Require all denied
│   ├── bootstrap.php                  # Session, PDO, Repository'ler, aktif kullanıcı & Cookie
│   ├── Database.php                   # Database::createPdo(): PDO
│   ├── Support/
│   │   ├── helpers.php                # e(), CSRF, Flash, PRG redirect, DateTime, RBAC (isManager/requireManager)
│   │   └── SimulatedRollbackException.php
│   ├── Models/
│   │   ├── Event.php                  # Üst sınıf: private alanlar, protected doğrulama, InvalidArgumentException
│   │   ├── WorkshopEvent.php          # extends Event (is-a): instructor, skillLevel, parent:: override
│   │   ├── ConferenceEvent.php        # extends Event (is-a): hallName, hasCertificate, parent:: override
│   │   └── EventFactory.php           # DB satırından uygun alt sınıf nesnesini üretir
│   └── Repositories/
│       ├── EventRepository.php        # Sticky GET arama, allow-list ORDER BY, PARAM_INT, M:N, UPDATE..CASE
│       ├── RegistrationRepository.php # FOR UPDATE Transaction (bilet kesme, ROLLBACK demo, atomik iptal/iade)
│       └── ReportRepository.php       # GROUP BY/HAVING, LEFT JOIN IS NULL, 4-Table INNER JOIN, Audit Logs
├── views/
│   ├── .htaccess                      # Require all denied
│   └── layout/
│       ├── header.php                 # Semantik HTML5, Cookie tema, Session kullanıcı değiştirici, Flash
│       └── footer.php
└── public/
    ├── assets/style.css               # Dark/Light tema CSS tasarım sistemi
    ├── index.php                      # Sticky GET Etkinlik Gezgini + KPI özetleri
    ├── event_detail.php               # OOP detay + Bilet Rezervasyonu (POST/CSRF/PRG) + Katılımcı iptal
    ├── register.php                   # POST-only atomik bilet kesme uç noktası
    ├── cancel_registration.php        # POST-only atomik iptal + kontenjan iadesi
    ├── create_event.php               # OOP doğrulamalı yeni etkinlik (Manager yetkili)
    ├── sync_status.php                # POST-only UPDATE ... CASE senkronizasyonu (Manager yetkili)
    ├── reports.php                    # Sticky GET analitik raporlar + Chart.js + SQL önizleme
    ├── audit.php                      # Sticky GET denetim logları (Manager yetkili)
    ├── preferences.php                # POST + Cookie (httponly, samesite=Lax) + PRG
    └── auth.php                       # Session Giriş / Kayıt / Rol Değiştirme (password_verify)
```

---

## 3. Veritabanı Şeması (MySQL / InnoDB)

Tüm 8 tablo `ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci` ile oluşturulmuştur. Parasal alanlarda kesinlik için `DECIMAL(8,2)`, kapasite ve kimliklerde `UNSIGNED` tamsayılar kullanılmıştır.

```mermaid
erDiagram
    ATTENDEES ||--o{ EVENTS : "olusturur"
    ATTENDEES ||--o{ REGISTRATIONS : "kayit_olur"
    ATTENDEES ||--o{ AUDIT_LOGS : "tetikler"
    VENUES ||--o{ EVENTS : "ev_sahipligi_yapar"
    EVENTS ||--o{ EVENT_TAGS : "etiketlenir"
    TAGS ||--o{ EVENT_TAGS : "baglanir"
    EVENTS ||--o{ REGISTRATIONS : "kontenjan_açar"
    REGISTRATIONS ||--|| PAYMENTS : "odeme_alir"

    ATTENDEES {
        int attendee_id PK
        varchar full_name
        varchar email UK
        varchar password_hash
        enum role "member, organizer, admin"
        datetime created_at
    }

    VENUES {
        int venue_id PK
        varchar name
        varchar city
        tinyint is_online
        smallint max_capacity
    }

    EVENTS {
        int event_id PK
        int venue_id FK
        int created_by FK
        varchar title
        text description
        enum event_type "workshop, conference"
        varchar instructor
        enum skill_level
        varchar hall_name
        tinyint has_certificate
        smallint capacity
        smallint remaining_seats
        decimal ticket_price
        datetime starts_at
        datetime ends_at
        enum status "OPEN, ALMOST_FULL, SOLD_OUT"
    }

    TAGS {
        int tag_id PK
        varchar name UK
        varchar color_hex
    }

    EVENT_TAGS {
        int event_id PK_FK
        int tag_id PK_FK
    }

    REGISTRATIONS {
        int registration_id PK
        int event_id FK
        int attendee_id FK
        varchar ticket_code UK
        varchar seat_note
        enum status "CONFIRMED, CANCELLED"
        datetime registered_at
    }

    PAYMENTS {
        int payment_id PK
        int registration_id UK_FK
        decimal amount
        enum payment_method "CARD, TRANSFER, FREE"
        enum payment_status "PAID, REFUNDED"
        datetime paid_at
    }

    AUDIT_LOGS {
        int log_id PK
        int attendee_id FK
        varchar action
        varchar entity_type
        int entity_id
        varchar details
        datetime created_at
    }
```

---

## 4. OOP Mimarisi: Kalıtım (`is-a`) vs Composition (`has-a`)

Projede kalıtım yalnızca gerçek **"is-a"** ilişkisi olan varlık modellerinde, veritabanı erişim sınıflarında ise **composition** kullanılmıştır:

```mermaid
classDiagram
    class Event {
        -?int eventId
        -string title
        -int capacity
        -int remainingSeats
        -float ticketPrice
        #normalizeRequiredText()
        #validateCapacity()
        #validateDateRange()
        +getTypeLabel() string
        +getSummary() string
    }

    class WorkshopEvent {
        -string instructor
        -string skillLevel
        -bool hasCertificate
        +getTypeLabel() string
        +getSummary() string
    }

    class ConferenceEvent {
        -string hallName
        -bool hasCertificate
        +getTypeLabel() string
        +getSummary() string
    }

    class EventRepository {
        -PDO pdo
        +searchEvents()
        +findEventDetail()
        +createEvent()
        +syncEventStatusesWithCase()
    }

    Event <|-- WorkshopEvent : extends (is-a)
    Event <|-- ConferenceEvent : extends (is-a)
    EventRepository o-- PDO : composition (has-a)
```

- Özellikler `private` tutulur; doğrulama yardımcıları (`normalizeRequiredText`, `validateCapacity`, `validateDateRange`) `protected` tanımlanarak alt sınıfların kuralları atlamadan kullanması sağlanır.
- Geçersiz veri girildiğinde kurucu `throw new InvalidArgumentException(...)` fırlatır; geçersiz nesne oluşturulamaz.
- Tüm PHP sınıf dosyaları `declare(strict_types=1);` ile başlar ve kapanış `?>` etiketi **içermez**.

---

## 5. InnoDB Transaction Akışı (`FOR UPDATE` + `COMMIT / ROLLBACK`)

Bilet rezervasyonu (`RegistrationRepository::bookTicket()`) tek bir atomik InnoDB işleminde çalışır:

```mermaid
flowchart TD
    A["POST /public/register.php (CSRF + Yetki + Doğrulama)"] --> B["$pdo->beginTransaction()"]
    B --> C["1. SELECT ... FROM events WHERE event_id = :id FOR UPDATE (Satır Kilidi)"]
    C --> D{"Mükerrer kayıt yok ve remaining_seats > 0 mı?"}
    D -- "Hayır" --> R["$pdo->rollBack() + DomainException"]
    D -- "Evet" --> E["2. UPDATE events: remaining_seats - 1 ve CASE ile status güncelle"]
    E --> F["3. INSERT registrations + INSERT payments"]
    F --> G{"Demo 'simulate_error' işaretli mi?"}
    G -- "Evet" --> R2["SimulatedRollbackException → $pdo->rollBack() (Kontenjan korunur!)"]
    G -- "Hayır" --> H["4. INSERT audit_logs + $pdo->commit()"]
    H --> I["PRG: header('Location: event_detail.php?id=...') + exit"]
```

Benzer şekilde bilet iptalinde (`cancelRegistration()`) tek transaction içinde kayıt `CANCELLED`, ödeme `REFUNDED`, kontenjan `+1` ve `audit_logs` güncellenir.

---

## 6. Öne Çıkan SQL Sorguları

### 6.1. `GROUP BY` + `HAVING` (Gelir, Katılımcı ve Doluluk Raporu)
```sql
SELECT e.event_id, e.title,
       COUNT(r.registration_id) AS confirmed_count,
       ROUND((COUNT(r.registration_id) / e.capacity) * 100, 1) AS occupancy_pct,
       COALESCE(SUM(p.amount), 0) AS total_revenue
FROM events AS e
INNER JOIN venues AS v ON v.venue_id = e.venue_id
INNER JOIN registrations AS r ON r.event_id = e.event_id AND r.status = 'CONFIRMED'
INNER JOIN payments AS p ON p.registration_id = r.registration_id AND p.payment_status = 'PAID'
GROUP BY e.event_id, e.title, e.capacity
HAVING total_revenue >= :min_revenue
   AND confirmed_count >= :min_attendees
   AND occupancy_pct >= :min_occupancy
ORDER BY total_revenue DESC, confirmed_count DESC, e.event_id ASC;
```

### 6.2. `LEFT JOIN ... WHERE ... IS NULL` (Hiç Kayıt Almayan Etkinlikler)
```sql
SELECT e.event_id, e.title, v.name AS venue_name, e.starts_at
FROM events AS e
INNER JOIN venues AS v ON v.venue_id = e.venue_id
LEFT JOIN registrations AS r
    ON r.event_id = e.event_id AND r.status = 'CONFIRMED'
WHERE r.registration_id IS NULL
ORDER BY e.starts_at ASC, e.event_id ASC;
```

### 6.3. 4 Tabloluk `INNER JOIN` + `PDO::PARAM_INT` Limit
```sql
SELECT r.ticket_code, a.full_name, e.title, p.amount, p.payment_method, p.payment_status
FROM attendees AS a
INNER JOIN registrations AS r ON a.attendee_id = r.attendee_id
INNER JOIN payments AS p ON r.registration_id = p.registration_id
INNER JOIN events AS e ON r.event_id = e.event_id
ORDER BY r.registered_at DESC, r.registration_id DESC
LIMIT :limit;
```

### 6.4. `UPDATE ... CASE` ile Durum Senkronizasyonu
```sql
UPDATE events
SET status = CASE
    WHEN remaining_seats = 0 THEN 'SOLD_OUT'
    WHEN remaining_seats <= GREATEST(1, FLOOR(capacity * 0.25)) THEN 'ALMOST_FULL'
    ELSE 'OPEN'
END;
```

---

## 7. Güvenlik, Cookie/Session ve Rol Tabanlı Yetkilendirme (RBAC)

| Güvenlik Katmanı | Uygulama |
| :--- | :--- |
| **Girdi Doğrulama** | `filter_input(INPUT_GET/INPUT_POST, ..., FILTER_VALIDATE_INT)`, `mb_strlen()`, `in_array(..., true)` |
| **SQL Injection Koruması** | Tüm veri değerleri PDO `prepare()` / `execute()` / `bindValue()`; `ORDER BY` sütunları için `match` **allow-list** |
| **XSS Koruması** | Tüm dinamik HTML çıktılarında `e()` (`htmlspecialchars(..., ENT_QUOTES \| ENT_SUBSTITUTE, 'UTF-8')`) |
| **CSRF & PRG** | Durum değiştiren tüm `POST` formlarında `$_SESSION['csrf_token']` + `hash_equals()` ve ardından `header('Location: ...'); exit;` |
| **Authentication** | `password_hash()` / `password_verify()` + `session_regenerate_id(true)` |
| **Authorization (RBAC)** | Sunucu tarafında `isManager()` & `requireManager()` + `cancelRegistration()` sahiplik kontrolü (`member` yalnız kendi biletini alır/iptal eder; `admin`/`organizer` etkinlik açar, gişe bileti keser, `UPDATE CASE` ve `audit.php` kullanır) |
| **Cookie vs Session** | Tema (`dark`/`light`) ve varsayılan limit **Cookie** (`httponly => true`, `samesite => 'Lax'`); aktif kullanıcı, CSRF ve Flash mesajlar **Session** |
| **Hata Yönetimi** | Özel istisna (`InvalidArgumentException`, `DomainException`) → Genel istisna (`PDOException`) `catch` sırası; ham hata `error_log()` ile loglanır, kullanıcıya gösterilmez |

---

## 8. 12 Ders Bölümü → Proje Eşleştirme Tablosu

| Bölüm | Ders Konusu | EventPass Karşılığı |
| :---: | :--- | :--- |
| **1** | MySQL Temelleri (`DECIMAL`, `UNSIGNED`, `PK`, `NULL`) | `sql/schema.sql` |
| **2** | `UPDATE CASE`, Transaction, `INNER/LEFT JOIN`, `GROUP BY/HAVING` | `RegistrationRepository.php`, `EventRepository.php`, `ReportRepository.php` |
| **3** | Semantik HTML5, `label for/id`, `name`, `e()` XSS kaçışı | `views/layout/header.php`, `src/Support/helpers.php` |
| **4** | `strict_types`, CRUD, `TIMESTAMPDIFF` + `DateTime`, Cookie/Session | `src/bootstrap.php`, `public/preferences.php`, `public/auth.php` |
| **5** | Fonksiyonlar, OOP, `__construct`, Encapsulation | `src/Models/Event.php` |
| **6** | Exceptions, Kalıtım (`extends`), `protected`, ayrı sınıf dosyaları | `WorkshopEvent.php`, `ConferenceEvent.php`, `public/register.php` |
| **7** | PDO (`ERRMODE_EXCEPTION`, `FETCH_ASSOC`, `PARAM_INT`), Composition | `src/Database.php`, `src/Repositories/*.php` |
| **8–11** | GET vs POST, Sticky Form (`hidden search=1`), Dinamik `<select>`, PRG, CSRF, RBAC | `public/index.php`, `public/event_detail.php`, `public/register.php` |
| **12** | PHP–Apache ↔ Python–Flask mimari eşleştirmesi | Bölüm 9 (aşağıdaki tablo) |

---

## 9. Bölüm 12 Özeti: PHP–Apache ↔ Python–Flask Karşılaştırması

| Kavram | EventPass (PHP–Apache) | Python–Flask Karşılığı |
| :--- | :--- | :--- |
| Sunucu Katmanı | XAMPP Apache + PHP Yorumlayıcısı | WSGI Sunucusu (Werkzeug/Gunicorn) + Flask |
| GET / POST Okuma | `$_GET`, `$_POST`, `filter_input()` | `request.args.get()`, `request.form.get()` |
| Yönlendirme (PRG) | `header('Location: ...'); exit;` | `return redirect(url_for(...))` |
| Veritabanı Erişimi | `PDO` (`prepare`, `bindValue`, `beginTransaction`) | `PyMySQL` (`cursor.execute`, `conn.begin`) |
| Şablon & Kaçış | `views/*.php` + `<?= e($v) ?>` | `templates/*.html` (Jinja2 otomatik kaçış) |

---

## 10. Kurulum, Doğrulama ve 3 Dakikalık Sunum Akışı

### Kurulum ve Test Komutları
```bash
# 1. Veritabanını (8 InnoDB tablosu + örnek veriler) sıfırdan kur
C:\xampp\php\php.exe C:\xampp\htdocs\eventpass\sql\init_db.php

# 2. Uçtan uca doğrulama testlerini çalıştır (InnoDB, OOP, RBAC, SQL, Canlı Apache HTTP 200)
C:\xampp\php\php.exe -d zend.assertions=1 -d assert.exception=1 C:\xampp\htdocs\eventpass\test_verify.php
```
Tarayıcı adresi: **http://localhost/eventpass** (Demo hesap şifresi: `demo1234`)

### 3 Dakikalık Canlı Sunum Senaryosu
1. **Sticky `GET` + Cookie (30 sn):** `index.php`'de arama + etiket + sıralama uygulayıp `F5` yapın (seçimler korunur); sağ üstten tema değiştirip Cookie tercihini gösterin.
2. **InnoDB `ROLLBACK` & `COMMIT` + PRG (60 sn):** Son 1 koltuklu *PHP 8 & PDO Atölyesi*'ne girin → önce *"Hata Simüle Et"* ile `ROLLBACK` yapıp koltuğun `1` kaldığını kanıtlayın → sonra bileti kesin (`SOLD_OUT` olur) → `F5` atıp PRG sayesinde çifte bilet kesilmediğini gösterin → **İptal Et** ile koltuğun geri açıldığını gösterin.
3. **OOP Kalıtım + RBAC Yetkilendirme (45 sn):** `create_event.php`'de `WorkshopEvent` / `ConferenceEvent` doğrulamasını gösterin; sol alttan `Mert Kaya (member)` rolüne geçip menünün daraldığını ve `create_event.php` URL'sinin sunucu tarafında engellendiğini kanıtlayın.
4. **İleri SQL Raporları (45 sn):** `reports.php`'de `GROUP BY / HAVING` eşiklerini değiştirin, `LEFT JOIN ... IS NULL` ile çıkan 2 boş etkinliği ve 1 kullanılmayan mekanı gösterip sunumu bitirin.
