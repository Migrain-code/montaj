<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\QuoteRequest;
use App\Models\User;
use App\Notifications\AppointmentReminderNotification;
use App\Notifications\PendingQuoteReminderNotification;
use App\Notifications\QuoteAssignedNotification;
use App\Notifications\QuoteCancelledNotification;
use App\Notifications\QuoteTakenAwayNotification;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Talep akışı bildirimleri: bekleyen talep, randevu hatırlatması, iş alındı, iş iptali.
 */
class QuoteNotificationsTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function user(UserRole $role, array $attributes = []): User
    {
        static $n = 0;
        $n++;

        return User::create($attributes + [
            'name' => $role->label().' '.$n,
            'email' => "bildirim{$n}@example.com",
            'password' => 'password',
            'role' => $role,
            'is_active' => true,
        ]);
    }

    private function quote(array $attributes = []): QuoteRequest
    {
        return QuoteRequest::create($attributes + [
            'name' => 'Müşteri', 'phone' => '05321112233', 'kvkk_accepted' => true, 'status' => QuoteRequest::STATUS_NEW,
        ]);
    }

    private function admin(): User
    {
        return User::where('email', 'admin@example.com')->firstOrFail();
    }

    /** İstanbul saatiyle "şimdi". */
    private function at(string $local): void
    {
        Carbon::setTestNow(Carbon::parse($local, 'Europe/Istanbul')->utc());
    }

    // ---------- Bekleyen talep ----------

    public function test_quote_waiting_over_30_minutes_alerts_admin_and_representatives_once(): void
    {
        $rep = $this->user(UserRole::MusteriTemsilcisi);
        $staff = $this->user(UserRole::Personel);
        $installer = $this->user(UserRole::Montajci);

        $this->at('2026-12-14 10:00');
        $quote = $this->quote();

        $this->at('2026-12-14 10:20');
        $this->artisan('quotes:remind')->assertSuccessful();
        Notification::assertNothingSent();

        $this->at('2026-12-14 10:45');
        $this->artisan('quotes:remind')->assertSuccessful();
        Notification::assertSentTo([$this->admin(), $rep], PendingQuoteReminderNotification::class,
            fn ($n) => $n->quote->is($quote) && $n->toWebPush($rep)->title === 'Talep 45 dakikadır bekliyor');
        Notification::assertNotSentTo([$staff, $installer], PendingQuoteReminderNotification::class);

        $this->at('2026-12-14 11:30');
        $this->artisan('quotes:remind')->assertSuccessful();
        Notification::assertSentToTimes($rep, PendingQuoteReminderNotification::class, 1);
    }

    public function test_handled_old_and_night_quotes_are_not_alerted(): void
    {
        $rep = $this->user(UserRole::MusteriTemsilcisi);

        $this->at('2026-12-14 09:00');
        $this->quote(['status' => QuoteRequest::STATUS_CONTACTED]);   // ilgilenilmiş

        $this->at('2026-12-13 08:00');
        $this->quote();                                               // 12 saatten eski

        $this->at('2026-12-14 10:00');
        $this->artisan('quotes:remind')->assertSuccessful();
        Notification::assertNothingSent();

        // Gece gelen talep: sessiz saatlerde değil, sabah uyarılır.
        $this->at('2026-12-14 22:00');
        $this->quote();
        $this->at('2026-12-14 23:00');
        $this->artisan('quotes:remind')->assertSuccessful();
        Notification::assertNothingSent();

        $this->at('2026-12-15 08:05');
        $this->artisan('quotes:remind')->assertSuccessful();
        Notification::assertSentTo($rep, PendingQuoteReminderNotification::class,
            fn ($n) => $n->toWebPush($rep)->title === 'Talep 10 saattir bekliyor');
    }

    // ---------- Randevu ----------

    public function test_installer_is_reminded_on_the_appointment_day_morning_once(): void
    {
        $installer = $this->user(UserRole::Montajci);
        $other = $this->user(UserRole::Montajci);

        $this->at('2026-12-14 15:00');
        $today = $this->quote(['status' => QuoteRequest::STATUS_SCHEDULED, 'preferred_date' => '2026-12-15', 'assigned_to' => $installer->id]);
        $this->quote(['status' => QuoteRequest::STATUS_SCHEDULED, 'preferred_date' => '2026-12-16', 'assigned_to' => $other->id]);
        $this->quote(['status' => QuoteRequest::STATUS_CANCELLED, 'preferred_date' => '2026-12-15', 'assigned_to' => $other->id]);

        // Önceki akşam ve sabah 08:00'den önce gitmez.
        $this->at('2026-12-15 07:55');
        $this->artisan('quotes:remind')->assertSuccessful();
        Notification::assertNothingSent();

        $this->at('2026-12-15 08:00');
        $this->artisan('quotes:remind')->assertSuccessful();
        Notification::assertSentTo($installer, AppointmentReminderNotification::class, fn ($n) => $n->quote->is($today)
            && $n->toWebPush($installer)->title === 'Bugün işin var');
        Notification::assertNotSentTo($other, AppointmentReminderNotification::class);

        $this->at('2026-12-15 12:00');
        $this->artisan('quotes:remind')->assertSuccessful();
        Notification::assertSentToTimes($installer, AppointmentReminderNotification::class, 1);
    }

    // ---------- İş alındı / iptal ----------

    public function test_reassigning_tells_the_previous_installer(): void
    {
        $first = $this->user(UserRole::Montajci);
        $second = $this->user(UserRole::Montajci);
        $quote = $this->quote();

        $this->actingAs($this->admin());
        $quote->assignTo($first, $this->admin());
        $quote->assignTo($second, $this->admin());

        Notification::assertSentTo($first, QuoteTakenAwayNotification::class,
            fn ($n) => $n->toWebPush($first)->title === 'Bu iş başkasına verildi'
                && str_ends_with($n->toWebPush($first)->url, '/admin/quote-requests'));
        Notification::assertSentTo($second, QuoteAssignedNotification::class);
        Notification::assertNotSentTo($second, QuoteTakenAwayNotification::class);
    }

    /** Panel formu kaydı transaction içinde yapar; gözlemci commit'ten SONRA çalışır. */
    public function test_previous_installer_is_found_when_saved_inside_a_transaction(): void
    {
        $first = $this->user(UserRole::Montajci);
        $second = $this->user(UserRole::Montajci);
        $quote = $this->quote();

        $this->actingAs($this->admin());
        $quote->assignTo($first, $this->admin());
        DB::transaction(fn () => $quote->update(['assigned_to' => $second->id]));

        Notification::assertSentTo($first, QuoteTakenAwayNotification::class);
        Notification::assertSentTo($second, QuoteAssignedNotification::class);
    }

    public function test_unassigning_tells_the_installer_the_job_was_taken(): void
    {
        $installer = $this->user(UserRole::Montajci);
        $quote = $this->quote();

        $this->actingAs($this->admin());
        $quote->assignTo($installer, $this->admin());
        $quote->update(['assigned_to' => null]);

        Notification::assertSentTo($installer, QuoteTakenAwayNotification::class,
            fn ($n) => $n->toWebPush($installer)->title === 'Bu iş senden alındı');
    }

    public function test_cancelling_an_assigned_job_tells_the_installer_once(): void
    {
        $installer = $this->user(UserRole::Montajci);
        $quote = $this->quote();

        $this->actingAs($this->admin());
        $quote->assignTo($installer, $this->admin());
        $quote->update(['status' => QuoteRequest::STATUS_CANCELLED]);
        $quote->update(['admin_notes' => 'Müşteri vazgeçti']);

        Notification::assertSentToTimes($installer, QuoteCancelledNotification::class, 1);
        Notification::assertSentTo($installer, QuoteCancelledNotification::class,
            fn ($n) => $n->toWebPush($installer)->title === 'İş iptal edildi, gitme');
    }

    public function test_finished_jobs_and_self_changes_do_not_notify(): void
    {
        $installer = $this->user(UserRole::Montajci);
        $quote = $this->quote();

        $this->actingAs($this->admin());
        $quote->assignTo($installer, $this->admin());
        $quote->update(['status' => QuoteRequest::STATUS_COMPLETED]);
        $quote->update(['assigned_to' => null]);

        Notification::assertNotSentTo($installer, QuoteTakenAwayNotification::class);

        // Montajcı kendi işini iptal ederse kendisine bildirim gitmez.
        $own = $this->quote();
        $own->assignTo($installer, $this->admin());
        $this->actingAs($installer);
        $own->update(['status' => QuoteRequest::STATUS_CANCELLED]);

        Notification::assertNotSentTo($installer, QuoteCancelledNotification::class);
    }

    public function test_reminder_runs_every_five_minutes_in_process(): void
    {
        $event = collect(app(Schedule::class)->events())
            ->first(fn ($e) => str_contains((string) $e->description, 'quotes:remind'));

        $this->assertNotNull($event);
        $this->assertSame('*/5 * * * *', $event->expression);
    }
}
