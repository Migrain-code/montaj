# Anlık bildirim (Web Push) planı

Tarih: 08.12.2026 · Kaynak: `Baykus-Masaustu-ve-Bildirim-Sistemi.md` incelemesi.
Sıra: **1) Kurye uygulaması** (`kurye_app`) → **2) BOSS** (patron uygulaması).

## 1. Ortak yapı

- Backend papyon: `laravel-notification-channels/webpush` paketi. Mesaj şifreli ve içerikli gider.
- Abonelikler `push_subscriptions` tablosunda (çok biçimli: `Courier` ve `User` aynı tablo). Yeni migration.
- Gönderim her zaman kuyrukta ve `afterCommit`. İstek içinde gönderilmez.
- VAPID anahtarları `.env`: `VAPID_PUBLIC_KEY`, `VAPID_PRIVATE_KEY`, `VAPID_SUBJECT` (`.env.example`'a boş örnek).
  Anahtar değişirse tüm abonelikler geçersiz olur.
- Güvenlik:
  - Abonelik adresi yalnız bilinen servislerden kabul edilir: `fcm.googleapis.com`, `*.push.apple.com`,
    `updates.push.services.mozilla.com`, `*.notify.windows.com` (aksi halde SSRF).
  - Herkes yalnız kendi aboneliğini kaydeder/siler. Alıcılar mekâna göre çözülür (IDOR testi şart).
  - Çıkışta, pasif/silinen kurye veya kullanıcıda abonelik silinir. 404/410 dönen abonelik silinir.
- Kilit ekranında kişisel veri yok: müşteri adı, telefon, adres yazılmaz.

## 2. Kurye bildirimleri

Yalnız restoran kuryesi (kurye uygulamasını kullananlar). Firma kuryesine (ByerSoft, Hızır Paket) gitmez.

| Tür | Ne zaman | Tetikleyen yer | Örnek metin |
|---|---|---|---|
| **K1 Yeni paket** | Kuryeye sipariş atanınca | `CourierOrder` oluşunca ya da `courier_id` değişince: POS ataması (`ManagesPosOperations` kurye atama) ve ana terminal eşitlemesi (`AutomationIngestService`) | «Yeni paket · #245 — 320 ₺ · Kapıda nakit» |
| **K2 Paket senden alındı** | Sipariş başka kuryeye verilince | Aynı yer, eski `courier_id`'ye | «#245 başka kuryeye verildi» |
| **K3 Sipariş iptal** | Atanmış, teslim edilmemiş sipariş iptal olunca | `Order.status` → 2 (POS, pazaryeri webhook'ları, panel düzeltmesi, eşitleme) | «#245 iptal edildi — götürme» |

- Tıklayınca: kurye uygulamasında o siparişin ayrıntısı (K2'de liste).
- Gönderilmez: teslim edilmiş/iptal sipariş için K1, 6 saatten eski sipariş (ana terminal geç eşitlerse
  eski atamalar yağmasın), aynı atama için ikinci kez.
- Sınır: mekânın interneti yoksa ana terminaldeki atama buluta ulaşmaz, bildirim de gitmez (liste de güncellenmez).
- Uygulama tarafı: `public/sw.js` (yalnız `push` + `notificationclick`, önbellek yok), «Bildirimleri aç» düğmesi,
  test bildirimi, iPhone'da «Ana Ekrana Ekle» yönlendirmesi. Manifest zaten var. Ön plandaki 20 sn yoklama ve ses kalır.

## 3. BOSS bildirimleri

Alıcı: mekân sahibi ve ilgili yetkisi olan kullanıcılar. Her bildirim BOSS'taki **Bildirimler** listesine de yazılır
(`user_notifications`). Tür başına aç/kapa `notification_permissions` üzerinden.

| Tür | Ne zaman | Tetikleyen yer | Kime (yetki) | Açılan sayfa | Varsayılan |
|---|---|---|---|---|---|
| **B1 Kasa farkı** | Kasa kapanışında sayılan ≠ sistem | `PlaceCashClosingService`, eşitlemede `AutomationIngestService` | Kasa kapanışını gören | Kasa raporu | Açık |
| **B2 Adisyon iptali** | Personel bir adisyonu iptal edince (tutar eşiği üstü) | `Order.status` → 2; pazaryeri kaynaklı iptaller hariç | Rapor yetkisi | O adisyon | Açık, eşik 0 ₺ |
| **B3 Yeni görüş / şikâyet** | Müşteri QR'dan görüş bırakınca | `Suggestion` oluşunca | Görüşleri gören | Görüş ve Öneriler | Açık |
| **B4 Gün sonu özeti** | Her sabah 09:00, önceki iş günü | Zamanlanmış komut | Rapor yetkisi | Raporlar (o gün) | Açık |
| **B5 Destek yanıtı** | Destek talebine yanıt gelince | `TicketService` (listeye zaten yazıyor) | Talebi açan | Destek talebi | Açık |
| **B6 Ana terminal eşitlenmiyor** *(sonraki)* | Açık mekânda X dakikadır eşitleme yok | Zamanlanmış kontrol | Sahip | Canlı durum | — |
| **B7 Yüksek ikram / indirim** *(sonraki)* | Eşik üstü ikram veya indirim | Satır bazlı, ayrıca tasarlanacak | Rapor yetkisi | O adisyon | — |

Bilerek gönderilmeyenler: her yeni sipariş (çok gürültülü), garson/hesap çağrısı (POS'un işi).

## 4. Ön koşullar (kullanıcıda)

- `kurye.eyyopos.com` ve `boss.eyyopos.com` HTTPS ile yayında olmalı.
- Canlıda kuyruk işçisi çalışıyor olmalı; zamanlayıcı (`schedule:run`) B4 için gerekli.
- VAPID anahtarları canlı `.env`'e eklenmeli.
- Gerçek cihaz testi: bir Android, bir iPhone (iOS 16.4+, ana ekrana eklenmiş).

## 5. Açık kararlar (varsayılanla ilerlenir)

1. Kurye bildiriminde adres yazsın mı? Varsayılan: hayır (kilit ekranında kişisel veri).
2. B2 iptal eşiği: varsayılan her iptal.
3. B4 saati: varsayılan 09:00.
