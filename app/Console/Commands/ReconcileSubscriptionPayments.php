<?php

namespace App\Console\Commands;

use App\Enums\PaymentStatusEnum;
use App\Models\Subscriber;
use App\Services\ConnectIPSService;
use App\Services\EsewaService;
use App\Services\Marketing\PaymentSource;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Both gateways confirm payments through the student's browser, so a closed tab
 * or an expired login leaves a paid checkout inactive. This asks the gateway
 * directly. It only ever activates: unpaid checkouts are left as they are.
 */
class ReconcileSubscriptionPayments extends Command
{
    protected $signature = 'subscriptions:reconcile-payments
        {--days=2 : Only check checkouts started in the last N days}
        {--dry-run : Show what would be activated without changing anything}';

    protected $description = 'Activate subscriptions that were paid for but never confirmed';

    public function handle(EsewaService $esewa, ConnectIPSService $connectIps): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $activated = $review = $unreachable = 0;

        Subscriber::query()
            ->where('payment_status', '!=', PaymentStatusEnum::PAYMENT_SUCCESS->value)
            ->where('subscribed_at', '>=', now()->subDays((int) $this->option('days')))
            ->chunkById(100, function ($rows) use ($esewa, $connectIps, $dryRun, &$activated, &$review, &$unreachable) {
                foreach ($rows as $row) {
                    $label = "#{$row->id} {$row->transaction_id} student {$row->student_profile_id} Rs {$row->paid} ({$row->subscribed_at})";

                    try {
                        $gateway = $this->gateway($row);
                        $result = match ($gateway) {
                            'esewa' => $esewa->checkStatus($row),
                            'connectips' => $connectIps->validatePayment($row),
                            default => [],
                        };

                        if ($result === null) {
                            $unreachable++;
                            $this->warn("No answer from {$gateway}: {$label}");
                            continue;
                        }
                        if (($result['status'] ?? null) !== ($gateway === 'esewa' ? 'COMPLETE' : 'SUCCESS')) {
                            continue;
                        }
                        // Ids were 5 random digits until November 2026, so an old one can belong to two checkouts.
                        if (Subscriber::where('transaction_id', $row->transaction_id)->count() > 1) {
                            $review++;
                            $this->warn("Paid, but the transaction id is used by several checkouts: {$label}");
                            continue;
                        }
                        if ($this->addedByAdminSince($row)) {
                            $review++;
                            $this->warn("Paid, but an admin already added a subscription: {$label}");
                            continue;
                        }

                        if (!$dryRun && !$row->activate()) {
                            continue; // the callback got there first
                        }
                        $activated++;
                        $this->info(($dryRun ? 'Would activate: ' : 'Activated: ') . $label);
                        if (!$dryRun) {
                            Log::info('Reconciled subscription payment', ['subscriber_id' => $row->id, 'gateway' => $gateway]);
                        }
                    } catch (Throwable $e) {
                        $unreachable++;
                        $this->error("{$label}: {$e->getMessage()}");
                        Log::error('Payment reconcile failed', ['subscriber_id' => $row->id, 'error' => $e->getMessage()]);
                    }
                }
            });

        $this->info(($dryRun ? 'Would activate' : 'Activated') . " {$activated}; needs review {$review}; could not check {$unreachable}.");

        return self::SUCCESS;
    }

    /** Checkouts store the payload they sent: eSewa's has transaction_uuid, ConnectIPS's has transaction_id. */
    private function gateway(Subscriber $row): ?string
    {
        $data = is_array($row->data) ? $row->data : [];

        return match (true) {
            isset($data['transaction_uuid']) => 'esewa',
            isset($data['transaction_id']) => 'connectips',
            default => null,
        };
    }

    /** Don't give the months twice when the admin already fixed this payment by hand. */
    private function addedByAdminSince(Subscriber $row): bool
    {
        return Subscriber::active()
            ->where('student_profile_id', $row->student_profile_id)
            ->where('id', '>', $row->id)
            ->get()
            ->contains(fn ($s) => PaymentSource::isManual($s->getRawOriginal('data')));
    }
}
