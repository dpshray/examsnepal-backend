<?php

namespace App\Models;

use App\Enums\PaymentStatusEnum;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class Subscriber extends Model
{
    public $timestamps = false;
    protected $fillable =
    [
        'student_profile_id',
        'subscription_type_id',
        'status',
        'paid',
        'price',
        'start_date',
        'end_date' ,
        'transaction_id',
        'subscribed_at',
        'data',
        'remark',
        'paid_in_paisa',
        'promo_code_id',
        'payment_status'
    ];

    protected function casts(){
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'data' => 'array'
        ];
    }

    /**
     * Unguessable, unique id shared by eSewa, ConnectIPS and admin-added subscriptions.
     * Public payment callbacks look rows up by this id, so it must not be enumerable.
     * 19 characters: within ConnectIPS's 20-character TXNID limit.
     */
    public static function newTransactionId(): string
    {
        do {
            $id = 'TXN' . now()->format('ymd') . strtoupper(\Illuminate\Support\Str::random(10));
        } while (static::where('transaction_id', $id)->exists());

        return $id;
    }

    /** Paid subscriptions that have not ended yet. */
    public function scopeActive(Builder $query): void
    {
        $query->where('status', 1)
            ->where('payment_status', PaymentStatusEnum::PAYMENT_SUCCESS->value)
            ->whereDate('end_date', '>=', today());
    }

    public static function activeFor(int $studentId): ?self
    {
        return static::active()->where('student_profile_id', $studentId)->orderByDesc('end_date')->first();
    }

    /** Months are added to the running subscription, or to today when there is none (never to an expired one). */
    public static function endDateAfter(?self $active, int $months): Carbon
    {
        return ($active ? $active->end_date->copy() : today())->addMonths($months);
    }

    /**
     * Turns a payment confirmed by the gateway into an active subscription.
     * The period is worked out now, not at checkout, because a missed callback
     * can be confirmed days later. Returns false if it was already settled.
     */
    public function activate(?array $data = null): bool
    {
        return DB::transaction(function () use ($data) {
            // One activation per student at a time, so two payments extend each other.
            StudentProfile::whereKey($this->student_profile_id)->lockForUpdate()->value('id');
            $this->refresh();

            if ($this->payment_status === PaymentStatusEnum::PAYMENT_SUCCESS->value) {
                return false;
            }

            $active = static::activeFor($this->student_profile_id);

            return $this->update([
                'status' => 1,
                'payment_status' => PaymentStatusEnum::PAYMENT_SUCCESS->value,
                'start_date' => $active ? $active->start_date : today(),
                'end_date' => static::endDateAfter($active, (int) $this->subscriptionType->duration),
            ] + ($data === null ? [] : ['data' => $data]));
        });
    }

    public function subscriptionType(){
        return $this->belongsTo(SubscriptionType::class);
    }
}
