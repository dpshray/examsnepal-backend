<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\AdminController;
use App\Http\Requests\Admin\AdminUpdateSubRequest;
use App\Models\StudentProfile;
use App\Models\Subscriber;
use App\Services\ConnectIPSService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Marketing\MarketingDatabaseTestCase;

class SubscriptionPaymentTest extends MarketingDatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Schema::table('subscribers', function (Blueprint $t) {
            $t->unsignedInteger('paid_in_paisa')->nullable();
            $t->unsignedBigInteger('promo_code_id')->nullable();
        });
        config([
            'esewa.merchant_code' => 'TEST',
            'esewa.secret_key' => 'secret',
            'esewa.status_check_url' => 'https://esewa.test/status',
            'esewa.app_redirect_base' => 'https://www.examsnepal.com/',
        ]);
        Http::preventStrayRequests();
    }

    private function checkout(int $student, string $gateway = 'esewa', array $attrs = []): Subscriber
    {
        $id = Subscriber::newTransactionId();

        return Subscriber::find($this->payment($student, $attrs + [
            'transaction_id' => $id,
            'payment_status' => 'PAYMENT_INIT',
            'status' => 0,
            'subscribed_at' => now()->subHour(),
            'paid_in_paisa' => 250000,
            'data' => json_encode($gateway === 'esewa' ? ['transaction_uuid' => $id] : ['transaction_id' => $id, 'token' => 't']),
        ]));
    }

    private function esewaCallback(Subscriber $row)
    {
        $data = [
            'transaction_code' => 'ABC', 'status' => 'COMPLETE', 'total_amount' => '2,500.0',
            'transaction_uuid' => $row->transaction_id, 'product_code' => 'TEST',
            'signed_field_names' => 'transaction_code,status,total_amount,transaction_uuid,product_code,signed_field_names',
        ];
        $message = implode(',', array_map(fn ($f) => "{$f}={$data[$f]}", explode(',', $data['signed_field_names'])));
        $data['signature'] = base64_encode(hash_hmac('sha256', $message, 'secret', true));

        return $this->get('/api/esewa/transaction-successfull?data=' . urlencode(base64_encode(json_encode($data))));
    }

    private function addByAdmin(int $student, int $type = 2): void
    {
        $request = AdminUpdateSubRequest::create('/', 'POST', ['subscription_type_id' => $type, 'remark' => 'paid offline']);
        $request->setContainer(app())->validateResolved();
        app(AdminController::class)->addorupdate($request, $student);
    }

    private function assertEndsOn(int $student, $date): void
    {
        $active = StudentProfile::find($student)->subscribed;
        $this->assertNotNull($active, 'student has no active subscription');
        $this->assertSame($date->toDateString(), $active->end_date->toDateString());
    }

    public function test_admin_renewal_of_a_lapsed_student_starts_today(): void
    {
        $student = $this->student();
        $this->payment($student, ['start_date' => today()->subYears(2), 'end_date' => today()->subYear()]);

        $this->addByAdmin($student);

        $this->assertEndsOn($student, today()->addMonths(3));
    }

    public function test_admin_renewal_extends_a_running_subscription(): void
    {
        $student = $this->student();
        $this->payment($student, ['end_date' => today()->addDays(20)]);

        $this->addByAdmin($student);

        $this->assertEndsOn($student, today()->addDays(20)->addMonths(3));
    }

    public function test_esewa_callback_checks_the_charged_amount_and_activates(): void
    {
        Http::fake(['esewa.test/*' => Http::response(['status' => 'COMPLETE', 'ref_id' => 'R1'])]);
        $student = $this->student();

        $this->esewaCallback($this->checkout($student))->assertRedirectContains('/payment/success');

        Http::assertSent(fn ($r) => (string) $r['total_amount'] === '2500');
        $this->assertEndsOn($student, today()->addMonths(3));
    }

    public function test_esewa_outage_leaves_payment_open_and_reconcile_activates_it(): void
    {
        Http::fakeSequence('esewa.test/*')->push('down', 503)->push(['status' => 'COMPLETE', 'ref_id' => 'R1']);
        $student = $this->student();
        $row = $this->checkout($student);

        $this->esewaCallback($row)->assertRedirectContains('reason=pending');
        $this->assertSame('PAYMENT_PENDING', $row->fresh()->payment_status);

        $this->artisan('subscriptions:reconcile-payments')->assertSuccessful();
        $this->assertEndsOn($student, today()->addMonths(3));
    }

    public function test_reconcile_activates_paid_connectips_checkouts_once(): void
    {
        $student = $this->student();
        $row = $this->checkout($student, 'connectips', ['payment_status' => 'PAYMENT_ERROR']);
        $this->partialMock(ConnectIPSService::class)->shouldReceive('validatePayment')->andReturn(['status' => 'SUCCESS']);

        $this->artisan('subscriptions:reconcile-payments', ['--dry-run' => true])->assertSuccessful();
        $this->assertSame('PAYMENT_ERROR', $row->fresh()->payment_status);

        $this->artisan('subscriptions:reconcile-payments')->assertSuccessful();
        $this->artisan('subscriptions:reconcile-payments')->assertSuccessful();
        $this->assertFalse($row->activate());
        $this->assertEndsOn($student, today()->addMonths(3));
    }

    public function test_connectips_can_be_rechecked_after_an_error(): void
    {
        $student = $this->student();
        $row = $this->checkout($student, 'connectips');
        $this->partialMock(ConnectIPSService::class)->shouldReceive('validatePayment')
            ->andReturn(null, ['status' => 'ERROR'], ['status' => 'SUCCESS']);
        $this->actingAs(StudentProfile::find($student));

        $check = fn () => app(ConnectIPSService::class)->transactionSuccessfull(['transaction_id' => $row->transaction_id])->status;
        $this->assertSame(['PENDING', 'ERROR', 'SUCCESS'], [$check(), $check(), $check()]);
        $this->assertEndsOn($student, today()->addMonths(3));
    }

    public function test_reconcile_skips_unpaid_and_already_fixed_by_admin(): void
    {
        $unpaid = $this->checkout($this->student());
        $student = $this->student();
        $fixed = $this->checkout($student);
        $this->addByAdmin($student);
        Http::fake(fn ($r) => Http::response(['status' => $r['transaction_uuid'] === $unpaid->transaction_id ? 'NOT_FOUND' : 'COMPLETE']));

        $this->artisan('subscriptions:reconcile-payments')->assertSuccessful();

        $this->assertSame('PAYMENT_INIT', $unpaid->fresh()->payment_status);
        $this->assertSame('PAYMENT_INIT', $fixed->fresh()->payment_status);
        $this->assertEndsOn($student, today()->addMonths(3));
    }
}
