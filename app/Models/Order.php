<?php

namespace App\Models;

use App\Http\Controllers\Utils\HelperController;
use App\Models\Pricing\OfferPackage;
use App\Models\Pricing\SubPlan;
use Eloquent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * App\Models\Order
 *
 * @property int $id
 * @property int $emp_id
 * @property string|null $user_id
 * @property string|null $plan_id
 * @property string|null $contact_no
 * @property string $crafty_id
 * @property string $razorpay_order_id
 * @property string|null $razorpay_payment_id
 * @property string|null $stripe_payment_intent_id
 * @property string|null $stripe_txn_id
 * @property string|null $order_id
 * @property string|null $subscription_id
 * @property string|null $subscription_type
 * @property string|null $payment_id
 * @property string $status
 * @property string|null $amount
 * @property string|null $paid
 * @property string $currency
 * @property int $has_offer
 * @property int $email_template_count
 * @property int $whatsapp_template_count
 * @property int $followup_call
 * @property string|null $followup_note
 * @property string $type
 * @property array $raw_notes
 * @property int $is_deleted
 * @property int $show_data
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read mixed $plan_items
 * @property-read OfferPackage|null $offerPackage
 * @property-read SubPlan|null $subPlan
 * @property-read Subscription|null $subscription
 * @property-read UserData|null $user
 * @method static Builder|Order newModelQuery()
 * @method static Builder|Order newQuery()
 * @method static Builder|Order query()
 * @method static Builder|Order whereAmount($value)
 * @method static Builder|Order whereContactNo($value)
 * @method static Builder|Order whereCreatedAt($value)
 * @method static Builder|Order whereCurrency($value)
 * @method static Builder|Order whereEmailTemplateCount($value)
 * @method static Builder|Order whereFollowupCall($value)
 * @method static Builder|Order whereFollowupNote($value)
 * @method static Builder|Order whereId($value)
 * @method static Builder|Order whereIsDeleted($value)
 * @method static Builder|Order wherePaid($value)
 * @method static Builder|Order wherePlanId($value)
 * @method static Builder|Order whereRawNotes($value)
 * @method static Builder|Order whereCraftyId($value)
 * @method static Builder|Order whereOrderId($value)
 * @method static Builder|Order wherePaymentId($value)
 * @method static Builder|Order whereRazorpayOrderId($value)
 * @method static Builder|Order whereRazorpayPaymentId($value)
 * @method static Builder|Order whereStatus($value)
 * @method static Builder|Order whereStripePaymentIntentId($value)
 * @method static Builder|Order whereStripeTxnId($value)
 * @method static Builder|Order whereType($value)
 * @method static Builder|Order whereHasOffer($value)
 * @method static Builder|Order whereUpdatedAt($value)
 * @method static Builder|Order whereUserId($value)
 * @method static Builder|Order whereWhatsappTemplateCount($value)
 * @method static Builder|Order whereSubscriptionId($value)
 * @mixin Eloquent
 */
class Order extends Model
{
    use HasFactory;

    protected $connection = 'mysql';
    protected $table = 'orders';

    protected $guarded = [];

    public static function generateCraftyId(): string
    {
        $txnId = HelperController::generateID('txn_');
        while (Order::whereCraftyId($txnId)->exists()) {
            $txnId = HelperController::generateID('txn_');
        }
        return $txnId;
    }

    public static function getOrderAssignEmpId($userId)
    {
        /** @var Order $previousOrderUser */
        $previousOrderUser = Order::whereUserId($userId)->whereNotNull('emp_id')
            ->where('emp_id', '!=', 0)
            ->orderBy('id', 'desc')
            ->first();

        if ($previousOrderUser) {
            $employee = User::whereId($previousOrderUser->emp_id)->whereStatus(1)->first();
            if($employee) return $previousOrderUser->emp_id;
        }

        return 0;
    }

    public function getRawNotesAttribute($value): array
    {
        if (is_array($value)) {
            return $value;
        }

        if (is_string($value)) {
            $decoded = json_decode($value, true);

            return is_array($decoded) ? $decoded : [];
        }

        return [];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(UserData::class, 'user_id', 'uid');
    }

    /**
     * Relationship for new_sub type orders - SubPlan
     */
    public function subPlan(): BelongsTo
    {
        return $this->belongsTo(SubPlan::class, 'plan_id', 'string_id')
            ->orWhere('id', $this->plan_id);
    }

    /**
     * Relationship for old_sub and offer type orders - Subscription
     */
    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class, 'plan_id');
    }

    public function offerPackage(): BelongsTo
    {
        return $this->belongsTo(OfferPackage::class, 'plan_id', 'string_id');
    }

    /**
     * Accessor for designs for template type orders
     */
    public function getDesigns(): Collection
    {
        if ($this->type !== 'template') {
            return collect();
        }

        $templateData = json_decode($this->plan_id, true);
        if (!is_array($templateData)) {
            return collect();
        }

        $designIds = collect($templateData)->pluck('id')->filter()->toArray();

        return Design::whereIn('string_id', $designIds)->get();
    }

    /**
     * Get contact number for the order
     */
    public function getContactNoAttribute(): ?string
    {
        if (!empty($this->contact_no)) {
            return $this->contact_no;
        }
        return $this->user?->contact_no;
    }
}
