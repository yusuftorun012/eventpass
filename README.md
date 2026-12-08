# EventPass — Akıllı Etkinlik, Atölye & Kontenjan Rezervasyon Sistemi (Saf PHP 8 + PDO + InnoDB)

**EventPass**, *İnternet Uygulamaları* dersinde işlenen **MySQL (InnoDB), HTML5, PHP 8 (Strict Types, OOP, Encapsulation, Inheritance, Exceptions, Cookie/Session), PDO Repository Mimarisi, GET/POST, Sticky Formlar, PRG & CSRF** konularının tamamını tek bir gerçek dünya uygulamasında birleştiren bir web projesidir.

---

## Çalıştırma (XAMPP)

1. **XAMPP Control Panel** üzerinden **Apache** ve **MySQL** servislerini başlatın.
2. Veritabanını ve örnek verileri kurun:
   ```bash
   C:\xampp\php\php.exe C:\xampp\htdocs\eventpass\sql\init_db.php
   ```
3. Tarayıcıda açın:
   - **http://localhost/eventpass** (otomatik olarak `public/index.php` adresine yönlendirir)
4. Doğrulama testlerini çalıştırın:
   ```bash
   C:\xampp\php\php.exe C:\xampp\htdocs\eventpass\test_verify.php
   ```

---

## 12 Ders Bölümü → Kod Haritası (Sunum / Savunma Rehberi)

| Bölüm | Konu | Projede Nerede? |
| :--- | :--- | :--- |
| **1. MySQL Temelleri** | `DECIMAL(8,2)`, `SMALLINT UNSIGNED`, `DATETIME`, `PRIMARY KEY`, `NOT NULL`, `DEFAULT` | `sql/schema.sql` |
| **2. İleri SQL & InnoDB** | • `START TRANSACTION` / `FOR UPDATE` / `COMMIT` / `ROLLBACK` (overbooking engeli)<br>• `UPDATE ... CASE` durum sınıflandırması<br>• 4 tabloluk `INNER JOIN` (`attendees → registrations → payments → events`)<br>• `LEFT JOIN ... WHERE ... IS NULL` (0 kayıtlı etkinlikler & boş mekanlar)<br>• `GROUP BY` + `HAVING` gelir/doluluk raporları | `src/Repositories/RegistrationRepository.php`<br>`src/Repositories/EventRepository.php`<br>`src/Repositories/ReportRepository.php` |
| **3. HTML & Güvenli Kaçış** | Semantik `<table>`, `<caption>`, `<th scope="col">`, `label for/id`, `name` zorunluluğu, `e()` (`htmlspecialchars`) | `views/layout/header.php`, `src/Support/helpers.php` |
| **4. PHP Web, Tarih, Cookie/Session** | `declare(strict_types=1);`, `TIMESTAMPDIFF` + PHP `DateTime` (`Europe/Istanbul`, `diff()`, `format()`), **Cookie** (`httponly`, `samesite=Lax` ile tema ve limit), **Session** (`session_start()`, `session_regenerate_id(true)`, `password_hash`/`password_verify`) | `src/bootstrap.php`, `public/preferences.php`, `public/auth.php`, `src/Support/helpers.php` |
| **5. Fonksiyonlar, OOP & Encapsulation** | `private` özellikler, `__construct` ve setter'da paylaşılan doğrulama kuralları | `src/Models/Event.php` |
| **6. Exception, Kalıtım, Protected & Dosya Ayrımı** | • Gerçek *"is-a"* kalıtım: `WorkshopEvent extends Event`, `ConferenceEvent extends Event` (`parent::__construct`, `parent::getSummary()` override)<br>• `protected` doğrulama metotları (`normalizeRequiredText`)<br>• Özel (`InvalidArgumentException`, `DomainException`) → Genel (`PDOException`) `catch` sırası + `error_log()`<br>• Sınıf dosyalarında kapanış `?>` yok, `require_once __DIR__` | `src/Models/Event.php`<br>`src/Models/WorkshopEvent.php`<br>`src/Models/ConferenceEvent.php`<br>`public/register.php`, `public/create_event.php` |
| **7. PDO & Repository Mimarisi** | • `Database::createPdo()` (`ERRMODE_EXCEPTION`, `FETCH_ASSOC`, `EMULATE_PREPARES => false`)<br>• **Composition:** Repository sınıfları `PDO`'dan kalıtım almaz, kurucuda `private PDO $pdo` alır<br>• `bindValue(..., PDO::PARAM_INT)` ve `ORDER BY` için `match` allow-list + ikincil tie-breaker (`event_id ASC`) | `src/Database.php`<br>`src/Repositories/EventRepository.php` |
| **8–11. HTML Formları, GET vs POST, Sticky Form, PRG** | • Sticky `GET` arama (`<input type="hidden" name="search" value="1">`, `filter_input(INPUT_GET, ..., FILTER_VALIDATE_INT)`, dinamik `<select>` etiketler)<br>• Durum değiştiren işlemler `POST` + **CSRF token** + **PRG** (`header("Location: ..."); exit;`) | `public/index.php`<br>`public/event_detail.php`<br>`public/register.php`<br>`public/cancel_registration.php` |
| **12. PHP–Apache ↔ Python–Flask Farkındalığı** | Aşağıdaki mimari eşleştirme tablosu | `README.md` |

---

## Bölüm 12 Özeti: EventPass (PHP–Apache) ↔ Python–Flask Eşleştirmesi

| Kavram | EventPass (Bu PHP Projesi) | Python–Flask Karşılığı |
| :--- | :--- | :--- |
| Sunucu Katmanı | XAMPP Apache + PHP Yorumlayıcısı | WSGI Sunucusu (Werkzeug/Gunicorn) + Flask |
| GET Parametresi | `$_GET['q']` / `filter_input(INPUT_GET, ...)` | `request.args.get('q', '')` |
| POST Parametresi | `$_POST['seat_note']` / `filter_input(INPUT_POST, ...)` | `request.form.get('seat_note', '')` |
| Yönlendirme (PRG) | `header('Location: ...'); exit;` | `return redirect(url_for(...))` |
| Veritabanı Sürücüsü | `PDO` (`prepare` / `execute` / `beginTransaction`) | `PyMySQL` (`cursor.execute` / `conn.begin`) |
| Görünüm / Kaçış | `views/` + `<?= e($val) ?>` | `templates/` + Jinja2 `{{ val }}` |
