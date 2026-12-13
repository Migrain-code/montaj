<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Filament\Pages\PushNotifications;
use App\Filament\Resources\Users\Pages\ManageUsers;
use App\Models\District;
use App\Models\Province;
use App\Models\PushDelivery;
use App\Models\PushSubscription;
use App\Models\QuoteRequest;
use App\Models\SentNotification;
use App\Models\Service;
use App\Models\User;
use App\Notifications\AdminMessageNotification;
use App\Notifications\NewQuoteRequestNotification;
use App\Notifications\QuoteAssignedNotification;
use App\Services\WebPush\Base64Url;
use App\Services\WebPush\Encryptor;
use App\Services\WebPush\P256;
use App\Services\WebPush\Vapid;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Panel PWA'sı ve anlık bildirim: yeni teklif talebi ve iş atama.
 */
class WebPushTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    /** Testteki "tarayıcı": gizli anahtarı bizde, gelen bildirimi çözebiliriz. */
    private array $device;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $keys = Vapid::generate();
        config([
            'webpush.vapid.public_key' => $keys['publicKey'],
            'webpush.vapid.private_key' => $keys['privateKey'],
            'webpush.vapid.subject' => 'mailto:test@example.com',
        ]);

        $this->device = P256::generate() + ['auth' => random_bytes(16)];
    }

    private function user(UserRole $role, array $attributes = []): User
    {
        static $n = 0;
        $n++;

        return User::create($attributes + [
            'name' => $role->label().' '.$n,
            'email' => "kisi{$n}@example.com",
            'password' => 'password',
            'role' => $role,
            'is_active' => true,
        ]);
    }

    private function subscribe(User $user, string $endpoint = 'https://fcm.googleapis.com/fcm/send/cihaz-1'): PushSubscription
    {
        return $user->updatePushSubscription(
            $endpoint,
            Base64Url::encode($this->device['public']),
            Base64Url::encode($this->device['auth']),
            'aes128gcm',
            'Mozilla/5.0 (Linux; Android 14) Chrome/131.0',
        );
    }

    /** Tarayıcının yaptığını yapar: RFC 8291 içeriğini çözer. */
    private function decrypt(string $body): array
    {
        $salt = substr($body, 0, 16);
        $idLength = ord($body[20]);
        $serverPublic = substr($body, 21, $idLength);
        $cipher = substr($body, 21 + $idLength);

        $secret = P256::sharedSecret(
            P256::privateKey($this->device['private'], $this->device['public']),
            P256::publicKey($serverPublic),
        );
        $ikm = hash_hkdf('sha256', $secret, 32, "WebPush: info\x00".$this->device['public'].$serverPublic, $this->device['auth']);
        $cek = hash_hkdf('sha256', $ikm, 16, "Content-Encoding: aes128gcm\x00", $salt);
        $nonce = hash_hkdf('sha256', $ikm, 12, "Content-Encoding: nonce\x00", $salt);

        $plain = openssl_decrypt(substr($cipher, 0, -16), 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, substr($cipher, -16));
        $this->assertNotFalse($plain, 'Bildirim içeriği çözülemedi.');
        $this->assertSame("\x02", substr($plain, -1));

        return json_decode(substr($plain, 0, -1), true);
    }

    private function quotePayload(array $overrides = []): array
    {
        $province = Province::where('slug', 'tekirdag')->first();

        return array_merge([
            'photos' => [UploadedFile::fake()->image('gardirop.jpg', 800, 600)],
            'name' => 'Gizli Müşteri',
            'phone' => '0532 987 65 43',
            'email' => 'gizli@example.com',
            'province_id' => $province->id,
            'district_id' => District::where('province_id', $province->id)->where('slug', 'cerkezkoy')->value('id'),
            'service_id' => Service::where('slug', 'gardirop-montaji')->value('id'),
            'message' => 'Gizli açıklama metni',
            'kvkk' => '1',
        ], $overrides);
    }

    // ---------- Şifreleme ve VAPID ----------

    public function test_payload_is_encrypted_for_the_device_and_decrypts(): void
    {
        $body = app(Encryptor::class)->encrypt('{"title":"Merhaba"}', Base64Url::encode($this->device['public']), Base64Url::encode($this->device['auth']));

        $this->assertStringNotContainsString('Merhaba', $body);
        $this->assertSame(['title' => 'Merhaba'], $this->decrypt($body));
    }

    public function test_vapid_header_is_a_valid_es256_token_for_the_push_service(): void
    {
        $header = app(Vapid::class)->authorization('https://fcm.googleapis.com/fcm/send/abc');

        $this->assertMatchesRegularExpression('/^vapid t=[\w-]+\.[\w-]+\.[\w-]+, k=[\w-]+$/', $header);
        [, $token, $key] = preg_split('/t=|, k=/', $header);
        [$h, $c, $s] = explode('.', $token);

        $claims = json_decode(Base64Url::decode($c), true);
        $this->assertSame('https://fcm.googleapis.com', $claims['aud']);
        $this->assertSame('mailto:test@example.com', $claims['sub']);
        $this->assertGreaterThan(time(), $claims['exp']);

        // Ham r||s imzasını DER'e çevirip openssl ile doğrula.
        $sig = Base64Url::decode($s);
        $int = function (string $v): string {
            $v = ltrim($v, "\x00") ?: "\x00";
            $v = ord($v[0]) > 127 ? "\x00".$v : $v;

            return "\x02".chr(strlen($v)).$v;
        };
        $der = $int(substr($sig, 0, 32)).$int(substr($sig, 32));
        $der = "\x30".chr(strlen($der)).$der;

        $this->assertSame(1, openssl_verify($h.'.'.$c, $der, P256::publicKey(Base64Url::decode($key)), OPENSSL_ALGO_SHA256));
    }

    public function test_keys_are_generated_once_when_env_is_empty(): void
    {
        config(['webpush.vapid.public_key' => null, 'webpush.vapid.private_key' => null]);

        $first = (new Vapid)->publicKey();

        Storage::disk('local')->assertExists(Vapid::FILE);
        $this->assertSame($first, (new Vapid)->publicKey());
        $this->assertSame(65, strlen(Base64Url::decode($first)));
    }

    // ---------- Yeni teklif talebi ----------

    public function test_new_quote_notifies_staff_devices_without_personal_data(): void
    {
        Http::fake(['fcm.googleapis.com/*' => Http::response('', 201)]);

        $representative = $this->user(UserRole::MusteriTemsilcisi);
        $this->subscribe($representative);

        $this->post('/teklif-al', $this->quotePayload())->assertRedirect(route('quote.thanks'));

        Http::assertSentCount(1);
        Http::assertSent(function (Request $request) {
            $payload = $this->decrypt($request->body());

            $this->assertSame('Yeni teklif talebi', $payload['title']);
            $this->assertStringContainsString('Gardırop', $payload['body']);
            $this->assertStringContainsString('Çerkezköy', $payload['body']);
            $this->assertStringEndsWith('/admin/quote-requests/'.QuoteRequest::latest('id')->value('id'), $payload['url']);

            // Kilit ekranında kişisel veri yok.
            foreach (['Gizli', '0532', '987', 'gizli@example.com', 'açıklama'] as $pii) {
                $this->assertStringNotContainsString($pii, json_encode($payload, JSON_UNESCAPED_UNICODE));
            }

            return $request->hasHeader('Content-Encoding', 'aes128gcm')
                && str_starts_with($request->header('Authorization')[0], 'vapid t=')
                && $request->hasHeader('Urgency', 'high');
        });

        // Paneldeki zil listesine de yazıldı.
        $this->assertSame(1, $representative->notifications()->count());
        $this->assertSame('Yeni teklif talebi', $representative->notifications()->first()->data['title']);
    }

    public function test_new_quote_goes_to_staff_roles_but_not_installers_or_inactive_users(): void
    {
        Notification::fake();

        $rep = $this->user(UserRole::MusteriTemsilcisi);
        $staff = $this->user(UserRole::Personel);
        $installer = $this->user(UserRole::Montajci);
        $inactive = $this->user(UserRole::Personel, ['is_active' => false]);
        $admin = User::where('email', 'admin@example.com')->firstOrFail();

        $this->post('/teklif-al', $this->quotePayload());

        Notification::assertSentTo([$rep, $staff, $admin], NewQuoteRequestNotification::class);
        Notification::assertNotSentTo([$installer, $inactive], NewQuoteRequestNotification::class);
    }

    public function test_notifications_are_queued_after_commit(): void
    {
        $notification = new NewQuoteRequestNotification(QuoteRequest::create(['name' => 'A', 'phone' => '05321112233', 'kvkk_accepted' => true]));

        $this->assertInstanceOf(ShouldQueue::class, $notification);
        $this->assertTrue($notification->afterCommit);
    }

    public function test_expired_subscription_is_removed(): void
    {
        Http::fake(['fcm.googleapis.com/*' => Http::response('', 410)]);

        $rep = $this->user(UserRole::MusteriTemsilcisi);
        $this->subscribe($rep);

        $this->post('/teklif-al', $this->quotePayload());

        $this->assertSame(0, PushSubscription::count());
    }

    // ---------- İş atama ----------

    public function test_installer_is_notified_once_when_assigned(): void
    {
        Notification::fake();

        $installer = $this->user(UserRole::Montajci);
        $quote = QuoteRequest::create(['name' => 'A', 'phone' => '05321112233', 'kvkk_accepted' => true, 'status' => QuoteRequest::STATUS_NEW]);
        $admin = User::where('email', 'admin@example.com')->firstOrFail();

        $this->actingAs($admin);
        $quote->assignTo($installer, $admin);
        $quote->update(['assignment_note' => 'Saat 14:00']);

        Notification::assertSentToTimes($installer, QuoteAssignedNotification::class, 1);
    }

    // ---------- Abonelik uçları ----------

    public function test_user_registers_and_removes_only_their_own_device(): void
    {
        $user = $this->user(UserRole::Personel);
        $other = $this->user(UserRole::Personel);
        $this->subscribe($other, 'https://fcm.googleapis.com/fcm/send/baskasi');

        $body = [
            'endpoint' => 'https://fcm.googleapis.com/fcm/send/benim',
            'keys' => ['p256dh' => Base64Url::encode($this->device['public']), 'auth' => Base64Url::encode($this->device['auth'])],
        ];

        $this->actingAs($user)->postJson('/admin/push/subscription', $body)->assertOk();
        $this->assertSame(1, $user->pushSubscriptions()->count());

        // Başkasının adresini bilse bile silemez.
        $this->actingAs($user)->deleteJson('/admin/push/subscription', ['endpoint' => 'https://fcm.googleapis.com/fcm/send/baskasi'])->assertOk();
        $this->assertSame(1, $other->pushSubscriptions()->count());

        $this->actingAs($user)->deleteJson('/admin/push/subscription', ['endpoint' => $body['endpoint']])->assertOk();
        $this->assertSame(0, $user->pushSubscriptions()->count());
    }

    public function test_unknown_push_hosts_and_bad_keys_are_rejected(): void
    {
        $user = $this->user(UserRole::Personel);
        $keys = ['p256dh' => Base64Url::encode($this->device['public']), 'auth' => Base64Url::encode($this->device['auth'])];

        foreach (['https://127.0.0.1/x', 'http://fcm.googleapis.com/x', 'https://evil.example/fcm.googleapis.com', 'https://fcm.googleapis.com.evil.example/x', 'https://fcm.googleapis.com:8443/x'] as $endpoint) {
            $this->actingAs($user)->postJson('/admin/push/subscription', ['endpoint' => $endpoint, 'keys' => $keys])->assertUnprocessable();
        }

        $this->actingAs($user)->postJson('/admin/push/subscription', [
            'endpoint' => 'https://web.push.apple.com/abc',
            'keys' => ['p256dh' => 'kisa', 'auth' => $keys['auth']],
        ])->assertUnprocessable();

        $this->actingAs($user)->postJson('/admin/push/subscription', ['endpoint' => 'https://web.push.apple.com/abc', 'keys' => $keys])->assertOk();
        $this->assertSame(1, PushSubscription::count());
    }

    public function test_guests_and_inactive_users_cannot_subscribe(): void
    {
        $this->postJson('/admin/push/subscription', [])->assertUnauthorized();

        $inactive = $this->user(UserRole::Personel, ['is_active' => false]);
        $this->actingAs($inactive)->postJson('/admin/push/subscription', [])->assertForbidden();
    }

    public function test_logout_and_deactivation_remove_devices(): void
    {
        $user = $this->user(UserRole::Personel);
        $this->subscribe($user);

        $this->actingAs($user)->withSession(['push_endpoint' => 'https://fcm.googleapis.com/fcm/send/cihaz-1']);
        auth()->logout();
        $this->assertSame(0, PushSubscription::count());

        $this->subscribe($user);
        $user->update(['is_active' => false]);
        $this->assertSame(0, PushSubscription::count());
    }

    public function test_same_browser_moves_to_the_user_who_enables_it_last(): void
    {
        $first = $this->user(UserRole::Personel);
        $second = $this->user(UserRole::Personel);

        $this->subscribe($first);
        $this->subscribe($second);

        $this->assertSame(0, $first->pushSubscriptions()->count());
        $this->assertSame(1, $second->pushSubscriptions()->count());
    }

    // ---------- Panel ----------

    public function test_settings_page_and_test_notification_work_for_every_role(): void
    {
        Http::fake(['fcm.googleapis.com/*' => Http::response('', 201)]);

        $installer = $this->user(UserRole::Montajci);
        $this->subscribe($installer);

        $this->actingAs($installer)->get('/admin/bildirimler')
            ->assertOk()
            ->assertSee('Bu cihazda bildirimleri aç')
            ->assertSee('Sana bir iş atandığında')
            ->assertSee('Android · Chrome');

        Livewire::actingAs($installer)->test(PushNotifications::class)->call('sendTest')->assertNotified('Test bildirimi gönderildi');

        Http::assertSent(fn (Request $request) => $this->decrypt($request->body())['title'] === 'Test bildirimi');
    }

    public function test_panel_is_installable_as_an_app(): void
    {
        $admin = User::where('email', 'admin@example.com')->firstOrFail();

        $this->actingAs($admin)->get('/admin')
            ->assertOk()
            ->assertSee('rel="manifest"', false)
            ->assertSee('name="webpush-key" content="'.config('webpush.vapid.public_key').'"', false)
            ->assertSee('js/admin-push.js', false)
            ->assertSee('Yeni teklif talebi gelince telefonunuza bildirim gelsin.');

        $manifest = $this->get('/admin-manifest.webmanifest')->assertOk()->json();
        $this->assertSame('/admin', $manifest['scope']);
        $this->assertSame('standalone', $manifest['display']);

        foreach ($manifest['icons'] as $icon) {
            $this->assertFileExists(public_path(parse_url($icon['src'], PHP_URL_PATH)));
        }
        $this->assertFileExists(public_path('admin-sw.js'));
    }

    // ---------- Süper yöneticinin elle gönderdiği bildirim ----------

    public function test_super_admin_sends_a_message_to_chosen_users(): void
    {
        Http::fake(['fcm.googleapis.com/*' => Http::response('', 201)]);
        config(['app.url' => 'https://dostmontaj.com']);

        $admin = User::where('email', 'admin@example.com')->firstOrFail();
        $chosen = $this->user(UserRole::Personel);
        $other = $this->user(UserRole::Personel);
        $this->subscribe($chosen);

        Livewire::actingAs($admin)->test(ManageUsers::class)
            ->callAction('sendMessage', [
                'everyone' => false,
                'recipients' => [$chosen->id],
                'title' => 'Yarın toplantı',
                'body' => 'Saat 09:00, depoda.',
                'url' => 'https://dostmontaj.com/admin/quote-requests',
            ])
            ->assertHasNoActionErrors()
            ->assertNotified('1 kişiye gönderildi');

        Http::assertSent(function (Request $request) {
            $payload = $this->decrypt($request->body());

            return $payload['title'] === 'Yarın toplantı'
                && $payload['body'] === 'Saat 09:00, depoda.'
                && str_ends_with($payload['url'], '/admin/quote-requests');
        });

        $this->assertSame(1, $chosen->notifications()->count());
        $this->assertSame(0, $other->notifications()->count());
    }

    public function test_message_to_everyone_skips_inactive_users(): void
    {
        Notification::fake();

        $admin = User::where('email', 'admin@example.com')->firstOrFail();
        $installer = $this->user(UserRole::Montajci);
        $inactive = $this->user(UserRole::Personel, ['is_active' => false]);

        Livewire::actingAs($admin)->test(ManageUsers::class)
            ->callAction('sendMessage', ['everyone' => true, 'title' => 'Duyuru', 'body' => 'Herkese merhaba.'])
            ->assertHasNoActionErrors();

        Notification::assertSentTo([$admin, $installer], AdminMessageNotification::class);
        Notification::assertNotSentTo($inactive, AdminMessageNotification::class);
    }

    public function test_row_and_bulk_actions_send_to_those_users(): void
    {
        Notification::fake();

        $admin = User::where('email', 'admin@example.com')->firstOrFail();
        $a = $this->user(UserRole::Personel);
        $b = $this->user(UserRole::Montajci);

        Livewire::actingAs($admin)->test(ManageUsers::class)
            ->callTableAction('sendMessageTo', $a, ['title' => 'Tek', 'body' => 'Sana özel.'])
            ->callTableBulkAction('sendMessageBulk', [$a, $b], ['title' => 'Toplu', 'body' => 'İkinize.']);

        Notification::assertSentToTimes($a, AdminMessageNotification::class, 2);
        Notification::assertSentToTimes($b, AdminMessageNotification::class, 1);
    }

    public function test_only_super_admin_can_send_messages(): void
    {
        $rep = $this->user(UserRole::MusteriTemsilcisi);

        $this->actingAs($rep)->get('/admin/users')->assertForbidden();
    }

    public function test_message_link_cannot_leave_the_site(): void
    {
        config(['app.url' => 'https://dostmontaj.com']);

        $this->assertSame(url('/admin/quote-requests/5'), AdminMessageNotification::normalizeUrl('/admin/quote-requests/5'));
        $this->assertSame(url('/admin/x?y=1'), AdminMessageNotification::normalizeUrl('https://www.dostmontaj.com/admin/x?y=1'));
        $this->assertSame(url('/admin'), AdminMessageNotification::normalizeUrl('https://kotu-site.example/giris'));
        $this->assertSame(url('/admin'), AdminMessageNotification::normalizeUrl(''));
    }

    // ---------- Gönderilen Bildirimler ----------

    public function test_delivery_result_is_recorded_per_recipient(): void
    {
        Http::fake(['fcm.googleapis.com/*' => Http::response('', 201)]);

        $withPhone = $this->user(UserRole::MusteriTemsilcisi);
        $withoutPhone = $this->user(UserRole::Personel);
        $this->subscribe($withPhone);

        $this->post('/teklif-al', $this->quotePayload());

        $row = SentNotification::query()->whereMorphedTo('notifiable', $withPhone)->firstOrFail();
        $this->assertSame('İletildi', $row->delivery->label);
        $this->assertSame('Yeni talep', $row->type_label);
        $this->assertStringEndsWith('/admin/quote-requests/'.QuoteRequest::latest('id')->value('id'), $row->target_url);

        $this->assertSame('Cihazı yok', SentNotification::query()->whereMorphedTo('notifiable', $withoutPhone)->firstOrFail()->delivery->label);
    }

    public function test_sent_notifications_page_is_for_super_admin_only(): void
    {
        Http::fake(['fcm.googleapis.com/*' => Http::response('', 500)]);

        $admin = User::where('email', 'admin@example.com')->firstOrFail();
        $rep = $this->user(UserRole::MusteriTemsilcisi);
        $this->subscribe($rep);
        $this->post('/teklif-al', $this->quotePayload());

        $this->actingAs($admin)->get('/admin/gonderilen-bildirimler')
            ->assertOk()
            ->assertSee('Yeni teklif talebi')
            ->assertSee($rep->name)
            ->assertSee('İletilemedi')
            ->assertSee('Okunmadı');

        // Aynı oturumda kullanıcı değişince Filament oturumu kapatır; temiz oturumla dene.
        $this->flushSession();
        $this->actingAs($rep)->get('/admin/gonderilen-bildirimler')->assertForbidden();
    }

    public function test_deleting_a_log_row_removes_its_delivery_record(): void
    {
        $rep = $this->user(UserRole::MusteriTemsilcisi);
        $this->post('/teklif-al', $this->quotePayload());

        $row = SentNotification::query()->whereMorphedTo('notifiable', $rep)->firstOrFail();
        $this->assertSame(1, PushDelivery::where('notification_id', $row->id)->count());

        $row->delete();
        $this->assertSame(0, PushDelivery::where('notification_id', $row->id)->count());
    }
}
