# Kişisel Gelir-Gider Takip Uygulaması

Öğrencilerin ve bireysel kullanıcıların gelir ve giderlerini kaydedebildiği, seçilen ayın toplam gelirini, toplam giderini ve **kalan bütçesini** gösteren Türkçe bir web uygulaması. Kategori bazında ve toplam **aylık bütçe limitleri**, **birikim hedefleri**, **aylık tekrarlayan gelir ve giderler**, **raporlar**, **özel kategoriler**, **dışa aktarma / yedekleme** ve **hesap yönetimi** de vardır. Her kullanıcı kendi hesabıyla giriş yapar ve **yalnızca kendi verilerini** görür.

- **Sunucu tarafı:** PHP (veritabanı yok; hesaplar, kayıtlar, bütçeler, hedefler, tekrarlayan tanımlar ve özel kategoriler `storage/` klasöründeki JSON dosyalarında)
- **Arayüz:** HTML, CSS ve yerel (framework'süz) JavaScript
- **Kurulum gerektiren bağımlılık yok:** Composer, npm veya harici kütüphane/yazı tipi/görsel kullanılmaz.
- XAMPP ile gelen PHP sürümleriyle uyumludur (PHP 7.4 ve üzeri; PHP 8.2 ile denenmiştir).

## Özellikler

- **Kullanıcı hesapları** – İlk açılışta "İlk hesabını oluştur" ekranı gelir. Sonraki ziyaretlerde giriş ekranı açılır; yeni kullanıcılar "Hesap oluştur" bağlantısıyla kendi hesabını açabilir.
- **Kişiye özel veriler** – Her kullanıcının kayıtları ayrı bir dosyada tutulur (`storage/records/<kullanıcı-kimliği>.json`). Hangi dosyanın kullanılacağı yalnızca oturumdaki kullanıcıdan belirlenir; bir kullanıcı başka birinin kayıtlarını göremez veya değiştiremez.
- **Kayıt ekleme, düzenleme ve silme** – Her kayıtta tür (Gelir/Gider), tutar, kategori, tarih ve isteğe bağlı açıklama bulunur.
- **Aylık özet** – Seçilen ayın toplam geliri, toplam gideri ve *Kalan bütçe* kartları; gelirin ne kadarının harcandığını gösteren ilerleme çubuğu.
- **Gider dağılımı** – Seçilen ayın giderlerinin kategorilere göre oranları.
- **Filtreleme ve arama** – Aya, türe (Tümü/Gelir/Gider) ve kategoriye göre filtreleme; açıklama ve kategori adında **arama** (Türkçe büyük/küçük harf duyarsız); **gelişmiş filtre** ile en düşük / en yüksek tutar ve **tarih aralığı**. Tarih aralığı seçilince liste seçili ay yerine o aralıktaki tüm kayıtları gösterir (özet kartları seçili ayda kalır).
- **Kayıt kopyalama** – Listedeki kopyala simgesi, aynı tür, tutar, kategori ve açıklamayla **bugünün tarihinde** yeni kayıt formu açar.
- **Özel kategoriler** – Hesap sayfasından gelir veya gider için kendi kategorilerinizi ekleyebilirsiniz (ör. *Evcil hayvan*). Varsayılan kategoriler silinemez; kayıt, limit veya tekrarlayan tanımda kullanılan özel kategori de silinemez.
- **Yaklaşan ödemeler** – Panel'de önümüzdeki 7 gün içinde günü gelecek tekrarlayan gelir ve giderler listelenir.
- **Kategori bütçeleri** (*Bütçeler* sekmesi) – Her ay, her gider kategorisi için bir aylık limit eklenir, düzenlenir veya silinir. Harcanan tutar yalnızca aynı ay ve kategorideki **gider** kayıtlarından hesaplanır (gelirler dahil edilmez). Her limit için ilerleme çubuğu, harcanan, kalan ve yüzde gösterilir. Limitin **%80'ine ulaşınca uyarı**, **%100'ü aşınca ayrı bir aşım uyarısı** ekranda (Panel'in üstünde ve Bütçeler sekmesinde) gösterilir; sekme üzerinde uyarı sayısı görünür. Tarayıcı bildirimi izni istenmez. Aynı ay + kategori için ikinci limit eklenemez; bu durumda form mevcut limiti düzenlemeye geçer. Geçen ayın limitleri tek tıkla bu aya kopyalanabilir. Ayrıca kategori ayırmadan **tüm giderler için toplam aylık limit** konabilir (aynı %80/%100 uyarılarıyla) ve **limitleri her yeni aya otomatik taşı** seçeneği açılabilir: yeni ayda hiç limit yoksa en yakın önceki ayın limitleri (toplam limit dahil) kendiliğinden kopyalanır.
- **Birikim hedefleri** (*Hedefler* sekmesi) – Birden fazla hedef (ad, hedef tutar, hedef tarihi, mevcut birikim). Hedefe **katkı** eklendikçe biriken, kalan tutar ve ilerleme güncellenir; katkı geçmişi görüntülenip tek tek silinebilir. Tamamlanan hedefler ve hedef tarihi geçmiş hedefler ayrıca işaretlenir; hedefe zamanında ulaşmak için aylık ayrılması gereken yaklaşık tutar gösterilir. **Katkılar gider kaydı olarak eklenmez**, böylece aynı para iki kez sayılmaz. **"Bu ay ne kadar ayırabilirim?"** kutusu, bu ayki gelir − gider + ay sonuna kadar gelecek tekrarlayan gelirler − ödenecek tekrarlayan giderler − bu ay hedeflere ayrılanlar hesabıyla önerilen tutarı gösterir.
- **Tekrarlayan gelir ve giderler** (*Tekrarlayan* sekmesi) – Kira, fatura, abonelik gibi aylık giderler ya da maaş, burs, harçlık gibi aylık gelirler (tür, ad, tutar, kategori, ilk/sonraki tarih, aktif/duraklatıldı). Günü geldiğinde normal bir **gelir veya gider kaydı** otomatik oluşturulur; bu kayıt toplamlarda, bütçelerde ve filtrelerde diğer kayıtlar gibi sayılır ve listede ↻ simgesiyle işaretlenir. Duraklatma, düzenleme ve silme desteklenir; tanım silinince geçmişte oluşturulan kayıtlar silinmez.
- **Raporlar** (*Raporlar* sekmesi) – Son 6 veya 12 ayın gelir/gider sütun grafiği ve net çizgisi (üzerine gelince ay ayrıntısı); geçen aya göre kategori bazında gider karşılaştırması ve öne çıkan değişimler (ör. *"Yemek harcaman geçen aya göre %30 arttı"*); yıl başından seçili aya kadar yıllık özet (toplam gelir/gider, biriktirilen, tasarruf oranı, en çok harcanan kategoriler, en çok/en az biriktirilen ay).
- **Hesap ve veriler** (sağ üstteki ada tıklayarak) – Şifre değiştirme, özel kategoriler, kayıtları **CSV** olarak indirme (Excel uyumlu, isteğe bağlı tarih aralığı), tüm verilerin **JSON yedeği**, yedekten **geri yükleme** ve **hesabı silme**.
- **Tarayıcı tercihleri** – Son seçilen ay, tür ve kategori filtreleri (her kullanıcı için ayrı), rapor dönemi (6/12 ay) ile açık/koyu tema `localStorage` içinde hatırlanır. **Gelir-gider kayıtları, bütçeler, hedefler ve tekrarlayan giderler `localStorage`'da tutulmaz**; hepsi PHP tarafından JSON dosyalarına yazılır.
- **Boş durumlar** – Henüz kayıt, bütçe limiti, hedef veya tekrarlayan gider yoksa ne yapılacağını anlatan bir ekran gösterilir.
- **Hata ve başarı mesajları** – Form alanlarının altında alan hataları, üstte genel hata kutusu, sağ altta bildirimler.
- **Duyarlı tasarım** – Mobil, tablet ve masaüstünde düzgün görünür; küçük ekranlarda kayıt listesi kart görünümüne geçer.

## Dosya yapısı

```
gelir-gider-takip/
├── index.php               Bütçe paneli (yalnızca giriş yapmış kullanıcıya açık)
├── login.php               Giriş sayfası (hiç hesap yoksa hesap oluşturmaya yönlendirir)
├── register.php            Hesap oluşturma sayfası
├── logout.php              Çıkış (yalnızca CSRF anahtarlı POST ile)
├── account.php             Hesap ve veriler sayfası (şifre, kategoriler, yedekleme, hesabı silme)
├── .htaccess               Dizin listelemeyi kapatır, gizli/yardımcı dosyaları engeller
├── README.md               Bu dosya
├── ornek-veri/             Deneme hesabı ve sentetik örnek veriler (storage/ içine kopyalanır, web erişimi kapalı)
├── api/
│   ├── records.php         Kayıtlar: listeleme (GET), ekleme/düzenleme/silme (POST)
│   ├── budgets.php         Kategori bütçe limitleri
│   ├── goals.php           Birikim hedefleri ve katkılar
│   ├── recurring.php       Tekrarlayan gelir ve giderler
│   ├── reports.php         Raporlar (aylık seri, geçen ay karşılaştırması, yıllık özet)
│   ├── categories.php      Özel kategoriler (listele, ekle, sil)
│   ├── account.php         Hesap bilgisi, şifre değiştirme, yedekten geri yükleme, hesabı silme
│   └── export.php          CSV ve JSON dosyası indirme
├── app/                    Sunucu tarafı kodlar (web'den erişim kapalı)
│   ├── .htaccess           "Require all denied"
│   ├── bootstrap.php       Ayarlar, sınıflar, URL ve servis yardımcıları
│   ├── config.php          Dosya yolları, kategoriler, şifre/oturum/tutar sınırları
│   ├── Auth.php            Oturum, CSRF anahtarı, bildirim mesajları, hatalı giriş sınırlaması
│   ├── UserRepository.php  Hesap oluşturma, şifre doğrulama (password_hash)
│   ├── JsonFile.php        Kilitli JSON okuma/yazma ve hata yönetimi
│   ├── JsonRecordStore.php Kullanıcının kayıt dosyası
│   ├── RecordService.php   Kayıt doğrulama, aylık özet, filtreleme, ekle/düzenle/sil
│   ├── BudgetService.php   Bütçe limitleri, harcanan/kalan/yüzde ve uyarı durumu
│   ├── GoalService.php     Birikim hedefleri ve katkı geçmişi
│   ├── RecurringService.php Tekrarlayan gelir/giderler, vadesi gelenlerin kayda eklenmesi, yaklaşan ödemeler
│   ├── CategoryService.php Kullanıcıya özel kategoriler
│   ├── ReportService.php   Rapor hesaplamaları
│   ├── BackupService.php   JSON yedeği, CSV, geri yükleme ve hesap verilerini silme
│   ├── Validate.php        Ortak doğrulama (tutar, tarih, metin) ve takvim yardımcıları
│   ├── api.php             API uç noktalarının ortak akışı (oturum, CSRF, hata yanıtları)
│   ├── exceptions.php      Doğrulama, "bulunamadı" ve çakışma hataları
│   ├── views.php           Giriş/kayıt/hesap sayfalarının ortak HTML parçaları
│   └── http.php            JSON yanıt ve istek yardımcıları, aynı kaynak kontrolü
├── assets/
│   ├── css/style.css       Tüm stiller (açık/koyu tema, duyarlı yerleşim)
│   └── js/
│       ├── theme.js        Tema tercihini sayfa çizilmeden uygular
│       ├── app.js          Ortak yardımcılar, sekmeler ve Panel (kayıtlar, özet, filtreler)
│       ├── budgets.js      Bütçeler sekmesi
│       ├── goals.js        Hedefler sekmesi
│       ├── recurring.js    Tekrarlayan sekmesi
│       ├── reports.js      Raporlar sekmesi (bağımlılıksız SVG grafik)
│       ├── account.js      Hesap ve veriler sayfası
│       └── auth.js         Giriş/kayıt sayfaları (şifreyi göster/gizle, tema)
└── storage/                Web erişimine kapalı veri klasörü (otomatik oluşur)
    ├── .htaccess           Bu klasöre web üzerinden erişimi engeller
    ├── users.json          Hesaplar (şifreler yalnızca özet olarak)
    ├── records/            Her kullanıcı için bir kayıt dosyası: <kimlik>.json
    ├── budgets/            Her kullanıcının bütçe limitleri: <kimlik>.json
    ├── goals/              Her kullanıcının hedefleri ve katkıları: <kimlik>.json
    ├── recurring/          Her kullanıcının tekrarlayan tanımları: <kimlik>.json
    ├── categories/         Her kullanıcının özel kategorileri: <kimlik>.json
    ├── backups/<kimlik>/   Geri yüklemeden önce alınan otomatik yedekler (son 5)
    ├── sessions/           PHP oturum dosyaları
    └── login_attempts.json Hatalı giriş denemeleri (geçici)
```

> `storage/` içindeki dosyalar ilk kullanımda otomatik oluşturulur. Yanlarında görülen `.lock` dosyaları yalnızca dosya kilitleme için kullanılır.

## XAMPP ile çalıştırma

1. **Proje klasörünü XAMPP'nin `htdocs` klasörüne koyun.**
   Örnek: `C:\xampp\htdocs\gelir-gider-takip\`
2. **XAMPP Control Panel'i açın ve Apache satırındaki _Start_ düğmesine basın.**
   (Bu uygulama MySQL kullanmaz; MySQL'i başlatmanız gerekmez.)
3. **Google Chrome'da şu adresi açın:**
   `http://localhost/gelir-gider-takip/`
   - İlk açılışta **"İlk hesabını oluştur"** ekranı gelir. Adınızı, kullanıcı adınızı ve şifrenizi girip hesabınızı oluşturun; otomatik olarak panele giriş yaparsınız.
   - Başka bir kişi kendi hesabını açmak için giriş ekranındaki **Hesap oluştur** bağlantısını kullanır.
   - Hazır verilerle denemek için hesap açmadan önce aşağıdaki **Deneme hesabı ve örnek veriler** adımını uygulayın (`demo` / `Demo2026`).
4. **Klasör izinleri (gerekirse):**
   PHP'nin (Apache'nin) `storage/` klasörüne ve alt klasörlerine yazabilmesi gerekir.
   - **Windows + XAMPP:** Genellikle ek bir ayar gerekmez. "Kayıt klasörüne yazılamıyor" gibi bir mesaj görürseniz `storage` klasörüne sağ tıklayın → *Özellikler* → *Güvenlik* sekmesinden Apache'yi çalıştıran kullanıcıya (çoğunlukla kendi kullanıcınız) **Değiştirme/Yazma** izni verin ve klasörün *Salt okunur* olmadığından emin olun.
   - **macOS/Linux (XAMPP):** `storage` klasörünü web sunucusu kullanıcısı için yazılabilir yapın, örneğin:
     `chmod -R 775 storage` ve gerekirse `sudo chown -R daemon storage` (XAMPP'de Apache genellikle `daemon` kullanıcısıyla çalışır).

> Uygulama klasörünün adını değiştirebilirsiniz (ör. `C:\xampp\htdocs\butcem\`). Arayüz, API adresleri ve oturum çerezi çalışan betiğin konumundan hesaplandığı için ek bir ayar gerekmez; adres `http://localhost/butcem/` olur.

### Deneme hesabı ve örnek veriler

Gerçek kullanıcı verileri GitHub'a yüklenmez (`storage/` klasörü `.gitignore` ile dışarıda bırakılır). Uygulamayı hazır verilerle denemek için depoda **yalnızca bu projeye ait, sentetik** bir deneme hesabı bulunur:

| Kullanıcı adı | Şifre |
|---|---|
| `demo` | `Demo2026` |

Kurulum (uygulamada henüz hesap açılmamışken):

1. `ornek-veri` klasöründeki **`users.json`** dosyasını ve **`records`, `budgets`, `goals`, `recurring`** klasörlerini `storage` klasörüne kopyalayın. (`.htaccess` dosyasını kopyalamanıza gerek yoktur; `storage` klasöründe zaten vardır.)
2. `http://localhost/gelir-gider-takip/` adresini açıp `demo` / `Demo2026` ile giriş yapın.

Örnek veriler: Ekim–Aralık 2026 için maaş, burs, kira, market, fatura, ulaşım gibi 25 gelir/gider kaydı; Aralık 2026 için *Market* (4.500 ₺) ve *Eğlence* (800 ₺) bütçe limitleri (Market limiti %80'i geçtiği için uyarı gösterir); bir birikim hedefi (*Yeni dizüstü bilgisayar*) ve bir tekrarlayan gider (*Ev kirası*, her ayın 2'si). Paneli açtıktan sonra ay seçiciyle **Aralık 2026**'ya gidin.

> **Dikkat:** `storage/users.json` zaten varsa (yani daha önce hesap açıldıysa) bu dosyanın üzerine kopyalamak mevcut hesapları siler. Örnek verileri yalnızca boş bir kurulumda kullanın. Deneme hesabı istenmezse bu adım atlanır; ilk açılışta **"İlk hesabını oluştur"** ekranından yeni bir hesap açılabilir.

### Önceki sürümden geçiş

Kullanıcı girişi eklenmeden önce kayıtlar tek bir `storage/records.json` dosyasında tutuluyordu. Bu dosya varsa, **oluşturulan ilk hesaba otomatik olarak aktarılır** (`storage/records/<kimlik>.json` olarak taşınır) ve kullanıcıya bununla ilgili bir mesaj gösterilir. Sonradan açılan hesaplar boş başlar.

## Kullanım

1. Giriş yapın (ya da hesap oluşturun). Sağ üstte adınız ve **Çıkış yap** düğmesi görünür.
2. Üst bölümdeki ay seçiciyle (‹ › okları, ay adına tıklayarak takvim veya *Bu ay* düğmesi) ayı seçin.
3. **Yeni kayıt ekle** düğmesiyle formu açın; türü (Gider/Gelir), tutarı, tarihi ve kategoriyi girin, isterseniz açıklama yazın.
4. Kayıt listesindeki kalem simgesiyle kaydı düzenleyin, çöp kutusu simgesiyle silin (silmeden önce onay istenir). Kopyala simgesi kaydı bugünün tarihiyle yeniden eklemeyi kolaylaştırır.
5. Liste üstündeki **Tümü / Gelir / Gider** düğmeleri ve kategori seçimiyle filtreleyin (bu filtreler bir sonraki ziyarette hatırlanır). Arama kutusuna yazdıkça liste süzülür; **Gelişmiş filtre** ile tutar aralığı ve tarih aralığı seçip *Uygula*'ya basın. Arama ve gelişmiş filtreler sayfa yenilenince temizlenir.

Sayfanın üstündeki sekmelerle bölümler arasında geçilir: **Panel**, **Bütçeler**, **Hedefler**, **Tekrarlayan**, **Raporlar**. Sekmelerin doğrudan adresleri de vardır, ör. `http://localhost/gelir-gider-takip/#butceler`, `#hedefler`, `#tekrarlayan`, `#raporlar`.

### Bütçeler
1. *Bütçeler* sekmesini açın. Limitler, üstteki ay seçicide seçili ay için gösterilir.
2. **Limit ekle** ile bir gider kategorisi ve aylık limit girin. O ay için zaten limiti olan kategori seçilirse form, mevcut limiti düzenlemeye geçer.
3. Listede her kategori için harcanan / limit, kalan tutar ve yüzde görünür. %80 ve üzeri sarı uyarı, %100'ün üzeri kırmızı **aşım** uyarısıdır. Yeni bir gider kaydı bir limiti %80'e ya da aşıma taşırsa kayıttan hemen sonra ayrıca bildirim gösterilir.
4. *Limiti olmayan harcamalar* bölümünden, o ay harcama yapılmış ama limiti olmayan kategorilere hızlıca limit ekleyebilirsiniz. **Geçen aydan kopyala** düğmesi, önceki ayın limitlerini (bu ayda olmayanları) kopyalar.
5. **Toplam aylık limit** kutusundan ayın tüm giderleri için tek bir üst sınır belirleyin (*Limiti kaldır* ile silinir).
6. **Limitleri her yeni aya otomatik taşı** anahtarını açarsanız, içinde bulunulan ay ve bir sonraki ay açıldığında o ayda hiç limit yoksa önceki ayın limitleri kopyalanır. Bir ay bir kez taşındıktan sonra, orada sildiğiniz limitler geri gelmez.

### Hedefler
1. *Hedefler* sekmesinde **Hedef ekle** ile ad, hedef tutar, hedef tarihi ve isterseniz mevcut birikimi girin.
2. Kenara para ayırdıkça karttaki **Katkı ekle** ile tutar, tarih ve isteğe bağlı not girin. **Geçmiş** düğmesi katkı listesini açar; yanlış girilen katkı buradan silinebilir.
3. Hedefe ulaşıldığında kart *Tamamlandı* olarak, hedef tarihi geçtiği hâlde tamamlanmadıysa *Süresi geçti* olarak işaretlenir.
4. Sekmenin üstündeki **"Bu ay ne kadar ayırabilirim?"** kutusu ve katkı formundaki öneri, bu ayki gelir-gider dengesine göre hedeflere ayırabileceğiniz tahmini tutarı gösterir (hesap her zaman *bugünün* ayına göre yapılır).

### Tekrarlayan gelir ve giderler
1. *Tekrarlayan* sekmesinde **Tekrarlayan ekle** ile türü (Gider/Gelir), adı, aylık tutarı, kategoriyi ve ilk tarihi girin.
2. Günü geldiğinde uygulama açıldığında o ayınki gelir veya gider kaydı olarak eklenir ve bildirim gösterilir. (Arka planda zamanlanmış bir görev yoktur; uygulama birkaç ay açılmazsa kaçırılan her ay bir sonraki açılışta **bir kez** eklenir.)
3. ⏸ düğmesiyle duraklatın, ▶ ile devam ettirin. Duraklatılan dönemler için geriye dönük kayıt oluşturulmaz; devam ettirince bugünden sonraki ilk ödeme gününden devam edilir.
4. Tanımı silmek, daha önce oluşturulmuş kayıtları silmez.

### Raporlar
1. *Raporlar* sekmesi üstteki ay seçicide seçili aya göre hazırlanır. *Son 6 ay* / *Son 12 ay* ile grafik dönemini değiştirin; bir ayın üzerine gelince gelir, gider ve net tutarı görünür.
2. *Geçen aya göre giderler* tablosu her gider kategorisi için iki ayı karşılaştırır; en az %10 ve 50 ₺ değişen kategoriler öne çıkarılır. Geçen ay harcama olmayan kategori *Yeni* olarak gösterilir.
3. *Yıllık özet*, seçili ayın yılında Ocak'tan seçili aya kadar olan kayıtları özetler.

### Hesap ve veriler
1. Sağ üstte adınıza tıklayarak *Hesap ve veriler* sayfasını açın.
2. **Şifre değiştir:** mevcut şifre ve iki kez yeni şifre. Art arda 5 hatalı mevcut şifre denemesinde işlem 15 dakika kilitlenir.
3. **Kategoriler:** türü seçip yeni kategori adını yazın. Kullanılmayan özel kategoriler çöp kutusu simgesiyle silinir.
4. **CSV indir:** isteğe bağlı başlangıç/bitiş tarihi seçip indirin. Dosya Excel'de doğrudan açılır (noktalı virgül ayraçlı, UTF-8 BOM'lu; giderler eksi tutarla).
5. **Yedeği indir:** tüm verilerinizi (kayıtlar, limitler, hedefler, tekrarlayan tanımlar, özel kategoriler) tek bir `.json` dosyası olarak indirir.
6. **Geri yükle:** bir yedek dosyası seçin; özetini gösteren onaydan sonra hesabınızdaki **tüm veriler** yedektekilerle değiştirilir. Geri yüklemeden önce mevcut verileriniz sunucuda `storage/backups/<kimlik>/` altına otomatik yedeklenir (son 5 tanesi saklanır). Yedekte olup tanımlı olmayan kategoriler özel kategori olarak eklenir.
7. **Hesabı sil:** şifrenizi girip onay kutusunu işaretleyin; hesabınız ve bütün veri dosyalarınız kalıcı olarak silinir ve oturum kapanır.

Tutarlar `150`, `150,50`, `150.50` veya `1.250,75` biçimlerinde girilebilir; en fazla iki ondalık basamağa izin verilir. Tutarlar Türk lirası biçiminde (ör. `₺1.250,75`) gösterilir.

## Teknik notlar

### Hesaplar ve oturum
- **Kullanıcı adı:** 3-32 karakter; İngilizce harf, rakam, nokta, alt çizgi ve tire. Büyük/küçük harf duyarsızdır ve benzersizdir.
- **Şifre:** en az 8 karakter, en az bir harf ve bir rakam. Şifreler `password_hash()` ile özetlenerek saklanır; düz metin şifre hiçbir yerde tutulmaz.
- **Oturum:** PHP oturumu kullanılır. Çerez `HttpOnly` ve `SameSite=Lax`'tir, yalnızca uygulama klasörü için geçerlidir. Girişte oturum kimliği yenilenir. 2 saat işlem yapılmazsa oturum kapanır.
- **Hatalı giriş sınırı:** Aynı kullanıcı adı ve IP adresiyle art arda 5 hatalı denemede giriş 15 dakika kilitlenir. Hata mesajı, kullanıcı adının mı şifrenin mi yanlış olduğunu belli etmez.
- **CSRF koruması:** Giriş, hesap oluşturma ve çıkış formları ile API'deki tüm değiştirme işlemleri oturuma bağlı gizli bir anahtar gerektirir.
- **Şifre değiştirme / hesap silme:** mevcut şifre doğrulanır; hatalı denemeler girişteki gibi sınırlandırılır. Şifre değişince oturum kimliği yenilenir.
- Bu ayarlar `app/config.php` içinden değiştirilebilir.

### Veri saklama
- Her kullanıcının kayıtları `storage/records/<kimlik>.json` dosyasında `{"version":1,"updated_at":"...","records":[...]}` biçiminde tutulur.
- Tutarlar **kuruş cinsinden tam sayı** (`amount_cents`) olarak saklanır ve tüm toplamlar tam sayılarla hesaplanır; bu sayede `0,1 + 0,2` gibi kayan nokta yuvarlama hataları oluşmaz.
- **Dosya kilitleme:** Okumalar paylaşımlı (`LOCK_SH`), yazmalar özel (`LOCK_EX`) kilitle yapılır. Okuma-değiştirme-yazma işlemi tek bir kilit altında gerçekleşir; veri önce geçici dosyaya yazılır, ardından asıl dosyanın yerine taşınır.
- JSON okuma/yazma hataları (bozuk dosya, izin sorunu, dolu disk vb.) anlaşılır Türkçe mesajlarla gösterilir. Bozuk bir dosya asla sessizce üzerine yazılmaz.

### Bütçe limitleri
- `storage/budgets/<kimlik>.json`: `{"version":1,"budgets":[{"id","month":"2026-12","category","limit_cents",...}]}`
- Dosyada ayrıca `totals` (`{"2026-12": kuruş}` – toplam aylık limitler), `settings.auto_carry` ve `carried_months` (otomatik taşıma yapılmış aylar) bulunabilir. Bu alanlar yoksa (eski dosyalar) varsayılan değerler kullanılır.
- Aynı ay + kategori için yalnızca bir limit olabilir; ikinci ekleme denemesi **HTTP 409** ve mevcut limit bilgisiyle reddedilir.
- Durum: harcanan > limit ise `over` (aşım), harcanan ≥ limitin %80'i ise `warning` (tam %100 dahil), aksi hâlde `ok`. Karşılaştırmalar kuruş cinsinden tam sayılarla yapılır.

### Birikim hedefleri
- `storage/goals/<kimlik>.json`: her hedefte `name`, `target_cents`, `target_date`, `initial_cents` ve `contributions` (katkı geçmişi: `amount_cents`, `date`, `note`) bulunur.
- Biriken = mevcut birikim + katkıların toplamı. Katkılar kayıt dosyasına yazılmaz, gelir-gider toplamlarını değiştirmez.
- Yeni hedefin tarihi bugünden önce olamaz; katkı tarihi bugünden sonra olamaz.

### Tekrarlayan tanımlar ve tekrar önleme
- `storage/recurring/<kimlik>.json`: her tanımda `type` (`expense`/`income`; eski tanımlarda yoksa gider kabul edilir), `name`, `amount_cents`, `category`, `day_of_month` (ödeme günü), `next_due_date`, `active`, `last_generated_date`, `generated_count` bulunur.
- Kayıtlar, sunucuya gelen istekte (Panel, Bütçeler, Hedefler, Tekrarlayan veya Raporlar açıldığında) işlenir: `next_due_date` bugün veya daha önceyse o tarih için tanımın türünde bir kayıt oluşturulur ve `next_due_date` bir sonraki aya ilerletilir. Kaçırılan aylar sırayla, her biri bir kez oluşturulur.
- Oluşturulan her kayıt `recurring_id` (tanım kimliği) ve `recurring_date` (ödeme tarihi) alanlarını taşır. Yeni kayıt eklemeden önce aynı `recurring_id` + `recurring_date` ile kayıt olup olmadığına bakılır; bu sayede sayfa yenilense, aynı anda iki sekme açılsa ya da tanım dosyası eski bir yedekten geri yüklense bile **aynı ödeme ikinci kez kaydedilmez**. İşlem, tanım ve kayıt dosyaları birlikte kilitlenerek yapılır.
- **Ay sonu kuralı:** Ödeme günü ilk tarihin gününden alınır ve korunur. 29, 30 veya 31 gibi bir gün, o gün olmayan aylarda **ayın son günü** olarak uygulanır (ör. 31 Ocak → 28/29 Şubat → 31 Mart → 30 Nisan).
- Geçmiş bir başlangıç tarihi en fazla 12 ay geriye seçilebilir; tek seferde en fazla 120 dönem işlenir.
- Oluşturulan kayıtlar normal kayıtlardır; düzenlenebilir veya silinebilir. Silinen bir otomatik kayıt yeniden oluşturulmaz (tanımın `next_due_date` değeri zaten ilerlemiştir).

### Özel kategoriler, raporlar ve yedekler
- `storage/categories/<kimlik>.json`: `{"version":1,"income":["..."],"expense":["..."]}`. Kategori adı 2-40 karakterdir; varsayılanlarla veya diğer türdekilerle aynı ad (büyük/küçük harf duyarsız) kullanılamaz; tür başına en fazla 50 özel kategori.
- Raporlar yalnızca okuma yapar ve kayıt dosyasından hesaplanır; ayrı bir rapor dosyası yoktur.
- JSON yedeği `{"app":"gelir-gider-takip","format_version":1,"exported_at","user","data":{records,budgets,goals,recurring,categories}}` biçimindedir; `data` altındaki her bölüm `storage/` içindeki ilgili dosyanın içeriğidir. Geri yüklemede her bölüm doğrulanır; geçersiz bir yedek hiçbir dosyayı değiştirmez.
- CSV'de formül olarak yorumlanabilecek (`=`, `+`, `-`, `@` ile başlayan) metin hücrelerinin başına `'` eklenir.

### API
| İstek | Açıklama |
|-------|----------|
| `GET api/records.php?month=2026-12&type=all&category=&q=&min=&max=&from=&to=` | Ayın özeti, gider dağılımı, filtrelenmiş kayıtlar (`from`/`to` verilirse o tarih aralığından), bütçe uyarıları ve önümüzdeki 7 günün tekrarlayanları (`upcoming`); önce vadesi gelen tekrarlayanlar işlenir |
| `POST api/records.php` `{"action":"create"\|"update"\|"delete", ...}` | Kayıt ekle / güncelle / sil |
| `GET api/budgets.php?month=2026-12` | Ayın limitleri (harcanan, kalan, yüzde, durum), toplam limit (`total_limit`), otomatik taşıma ayarı ve limiti olmayan harcamalar |
| `POST api/budgets.php` `{"action":"create"\|"update"\|"delete"\|"copy_previous"\|"set_total"\|"set_auto_carry", ...}` | Limit işlemleri |
| `GET api/goals.php` | Hedefler, ilerleme, katkı geçmişi ve bu ay ayrılabilecek tutar (`capacity`) |
| `POST api/goals.php` `{"action":"create"\|"update"\|"delete"\|"contribute"\|"delete_contribution", ...}` | Hedef ve katkı işlemleri |
| `GET api/recurring.php` | Tekrarlayan gelir ve giderler (önce vadesi gelenler kayda eklenir) |
| `POST api/recurring.php` `{"action":"create"\|"update"\|"set_active"\|"delete", "type":"expense"\|"income", ...}` | Tekrarlayan tanım işlemleri |
| `GET api/reports.php?month=2026-12&months=6` | Aylık seri (3-24 ay), geçen aya göre karşılaştırma, yıllık özet |
| `GET api/categories.php` | Varsayılan ve özel kategoriler (özel olanlarda kullanım sayıları) |
| `POST api/categories.php` `{"action":"add"\|"delete", "type", "name"}` | Özel kategori ekle / sil |
| `GET api/account.php` | Hesap bilgisi ve veri sayıları |
| `POST api/account.php` `{"action":"change_password"\|"restore"\|"delete_account", ...}` | Şifre değiştir, yedekten geri yükle (en fazla 10 MB), hesabı sil |
| `GET api/export.php?format=csv&from=&to=` / `?format=json` | CSV veya JSON yedeği indirir (oturum yoksa giriş sayfasına yönlendirir) |

Tüm istekler giriş yapılmış bir oturum gerektirir; oturum yoksa **401** döner ve arayüz giriş sayfasına yönlendirir. POST istekleri `Content-Type: application/json`, `X-Requested-With: fetch` ve `X-CSRF-Token` başlıklarını gerektirir; farklı bir kaynaktan (Origin) gelen istekler reddedilir. Hatalar `{"ok":false,"message":"...","errors":{"alan":"mesaj"}}` biçiminde döner (doğrulama hatası: HTTP 422, bulunamadı: 404, aynı ay + kategori limiti: 409).

### Doğrulama ve güvenlik
- Tüm veriler PHP tarafında doğrulanır: bilinmeyen tür, sıfır/negatif tutar, ikiden fazla ondalık basamak, geçersiz tarih (ör. 30 Şubat), türe uymayan kategori ve 200 karakteri aşan açıklama reddedilir. Bütçelerde yalnızca gider kategorileri, tekrarlayan tanımlarda türüne uygun kategoriler kabul edilir; hedef ve gider adları en fazla 60, katkı notları en fazla 100 karakterdir.
- Mevcut kayıt dosyalarının biçimi değişmedi; tekrarlayan tanımlardan oluşan kayıtlara yalnızca iki ek alan (`recurring_id`, `recurring_date`) eklenir. Eski kayıt, bütçe ve tekrarlayan dosyaları olduğu gibi okunur; yeni alanlar (`type`, `totals`, `settings`) yoksa varsayılanlar kullanılır.
- Kullanıcı metinleri arayüze `textContent` ile eklenir; HTML olarak yorumlanmaz (XSS'e karşı). PHP çıktıları `htmlspecialchars` ile kaçışlanır.
- `storage/` ve `app/` klasörleri `.htaccess` ile web erişimine kapalıdır; örneğin `http://localhost/gelir-gider-takip/storage/users.json` adresi **403 Forbidden** döndürür.

## Bilinen eksikler

- **Şifre sıfırlama yok.** Şifre unutulursa yalnızca `storage/users.json` elle düzenlenerek hesap silinebilir (bkz. *Sorun giderme*).
- **Tek para birimi:** Tüm tutarlar Türk lirası (₺) kabul edilir; döviz desteği yoktur.
- **Veritabanı yok:** Veriler JSON dosyalarında tutulur. Kişisel kullanım için yeterlidir; çok sayıda eşzamanlı kullanıcı veya on binlerce kayıt için bir veritabanı daha uygun olur.
- **Tekrarlayan kayıtlar** sunucuda zamanlanmış bir görevle değil, kullanıcı uygulamayı açtığında (Panel yüklenirken) oluşturulur. Uygulama uzun süre açılmazsa kaçırılan kayıtlar bir sonraki açılışta topluca eklenir.
- **Arama ve gelişmiş filtreler** (tutar/tarih aralığı) sayfa yenilenince sıfırlanır; yalnızca ay, tür ve kategori filtresi hatırlanır.
- **Otomatik test paketi yok;** özellikler elle ve `curl` istekleriyle denenmiştir.
- Bildirimler yalnızca uygulama ekranında gösterilir; e-posta veya tarayıcı bildirimi gönderilmez.

## Sorun giderme

| Sorun | Çözüm |
|-------|-------|
| "Sunucuya ulaşılamadı" | XAMPP Control Panel'de Apache'nin çalıştığını (yeşil) kontrol edin. |
| "Kayıt klasörüne (storage/) yazılamıyor" | Yukarıdaki *Klasör izinleri* adımını uygulayın. |
| "Veri dosyası geçerli bir JSON değil" | İlgili dosya (`storage/users.json`, `storage/records/...json`, `storage/budgets/...json` vb.) elle bozulmuş olabilir; dosyayı düzeltin veya yedeğini alıp silin. |
| Tekrarlayan kayıt oluşmadı | Tanımın *Aktif* olduğunu ve *Sonraki ödeme* tarihinin bugün veya daha önce olduğunu kontrol edin. Kayıt, uygulama açıldığında eklenir. |
| Bütçe uyarısı görünmüyor | Uyarı yalnızca limitin %80'ine ulaşılınca çıkar ve yalnızca aynı ay + kategorideki **gider** kayıtları sayılır. Ay seçicide doğru ayın seçili olduğundan emin olun. |
| "Form süresi doldu veya geçersiz" | Sayfa uzun süre açık kalmış olabilir; sayfayı yenileyip tekrar deneyin. |
| Kategori silinemiyor | Kategori bir kayıtta, limitte veya tekrarlayan tanımda kullanılıyordur. Önce bunları başka kategoriye taşıyın ya da silin. Varsayılan kategoriler silinemez. |
| "Bu dosya bir Gelir-Gider Takip yedeği değil" | Yalnızca *Hesap ve veriler → Yedeği indir* ile alınan `.json` dosyaları geri yüklenebilir. CSV dosyası geri yüklenemez. |
| Yanlış yedeği geri yükledim | Geri yüklemeden önceki durum `storage/backups/<kimlik>/geri-yukleme-oncesi-*.json` dosyasındadır; bu dosyayı *Geri yükle* ile tekrar yükleyin. |
| Şifremi unuttum | Şifre sıfırlama yoktur. Yönetici `storage/users.json` içinden ilgili hesabı silebilir; bu durumda o hesabın veri dosyaları (`storage/records/`, `budgets/`, `goals/`, `recurring/`, `categories/` altındaki `<kimlik>.json`) da elle silinmeli ya da yeni hesaba taşınmalıdır. Giriş yapabildiğiniz sürece şifrenizi *Hesap ve veriler* sayfasından değiştirebilirsiniz. |
| Sayfa açılıyor ama stil yok | Adresin `http://localhost/...` ile başladığından emin olun; dosyayı doğrudan (`file://`) açmayın. |
| Port 80 meşgul | XAMPP'de Apache portunu değiştirdiyseniz adrese portu ekleyin, ör. `http://localhost:8080/gelir-gider-takip/`. |
