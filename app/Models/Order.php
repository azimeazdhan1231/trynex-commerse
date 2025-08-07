<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Support\Str;

class Order extends Model
{
    use HasFactory;

    protected $fillable = [
        'order_number',
        'user_id',
        'status',
        'subtotal',
        'tax_amount',
        'shipping_amount',
        'discount_amount',
        'total',
        'currency',
        'coupon_id',
        'coupon_code',
        'payment_status',
        'payment_method',
        'payment_intent_id',
        'billing_address',
        'shipping_address',
        'notes',
        'admin_notes',
        'shipped_at',
        'delivered_at',
        'tracking_number',
        'shipping_carrier',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'subtotal' => 'decimal:2',
            'tax_amount' => 'decimal:2',
            'shipping_amount' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'total' => 'decimal:2',
            'billing_address' => 'json',
            'shipping_address' => 'json',
            'metadata' => 'json',
            'shipped_at' => 'datetime',
            'delivered_at' => 'datetime',
        ];
    }

    /**
     * Boot the model.
     */
    protected static function boot()
    {
        parent::boot();
        
        static::creating(function ($order) {
            if (empty($order->order_number)) {
                $order->order_number = static::generateOrderNumber();
            }
        });
    }

    /**
     * Generate a unique order number.
     */
    public static function generateOrderNumber(): string
    {
        do {
            $orderNumber = 'ORD-' . date('Y') . '-' . strtoupper(Str::random(8));
        } while (static::where('order_number', $orderNumber)->exists());
        
        return $orderNumber;
    }

    /**
     * Get the user that owns the order.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the coupon used for this order.
     */
    public function coupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class);
    }

    /**
     * Get the order items.
     */
    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    /**
     * Get the payments for this order.
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /**
     * Get the reviews for this order.
     */
    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    /**
     * Get the completed payment for this order.
     */
    public function completedPayment()
    {
        return $this->payments()->where('status', 'completed')->first();
    }

    /**
     * Check if the order is paid.
     */
    protected function isPaid(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->payment_status === 'paid',
        );
    }

    /**
     * Check if the order is pending.
     */
    protected function isPending(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->status === 'pending',
        );
    }

    /**
     * Check if the order is processing.
     */
    protected function isProcessing(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->status === 'processing',
        );
    }

    /**
     * Check if the order is shipped.
     */
    protected function isShipped(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->status === 'shipped',
        );
    }

    /**
     * Check if the order is delivered.
     */
    protected function isDelivered(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->status === 'delivered',
        );
    }

    /**
     * Check if the order is cancelled.
     */
    protected function isCancelled(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->status === 'cancelled',
        );
    }

    /**
     * Check if the order is refunded.
     */
    protected function isRefunded(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->status === 'refunded',
        );
    }

    /**
     * Check if the order can be cancelled.
     */
    public function canBeCancelled(): bool
    {
        return in_array($this->status, ['pending', 'processing']) && !$this->is_shipped;
    }

    /**
     * Check if the order can be refunded.
     */
    public function canBeRefunded(): bool
    {
        return $this->is_paid && !$this->is_refunded;
    }

    /**
     * Get the order status display name.
     */
    public function getStatusDisplayName(): string
    {
        return match($this->status) {
            'pending' => 'Pending',
            'processing' => 'Processing',
            'shipped' => 'Shipped',
            'delivered' => 'Delivered',
            'cancelled' => 'Cancelled',
            'refunded' => 'Refunded',
            default => ucfirst($this->status),
        };
    }

    /**
     * Get the payment status display name.
     */
    public function getPaymentStatusDisplayName(): string
    {
        return match($this->payment_status) {
            'pending' => 'Pending',
            'paid' => 'Paid',
            'failed' => 'Failed',
            'refunded' => 'Refunded',
            'partially_refunded' => 'Partially Refunded',
            default => ucfirst($this->payment_status),
        };
    }

    /**
     * Calculate totals based on items.
     */
    public function calculateTotals(): void
    {
        $this->subtotal = $this->items()->sum('total');
        
        // Calculate tax (you can implement tax calculation logic here)
        $this->tax_amount = $this->subtotal * 0.1; // 10% tax example
        
        // Calculate total
        $total = $this->subtotal + $this->tax_amount + $this->shipping_amount - $this->discount_amount;
        $this->total = max(0, $total);
        
        $this->save();
    }

    /**
     * Mark order as shipped.
     */
    public function markAsShipped(string $trackingNumber = null, string $carrier = null): void
    {
        $this->update([
            'status' => 'shipped',
            'shipped_at' => now(),
            'tracking_number' => $trackingNumber,
            'shipping_carrier' => $carrier,
        ]);
    }

    /**
     * Mark order as delivered.
     */
    public function markAsDelivered(): void
    {
        $this->update([
            'status' => 'delivered',
            'delivered_at' => now(),
        ]);
    }

    /**
     * Cancel the order.
     */
    public function cancel(string $reason = null): bool
    {
        if (!$this->canBeCancelled()) {
            return false;
        }

        $this->update([
            'status' => 'cancelled',
            'admin_notes' => $reason ? "Cancelled: {$reason}" : 'Cancelled',
        ]);

        // Restore stock for all items
        foreach ($this->items as $item) {
            if ($item->product) {
                $item->product->restoreStock($item->quantity);
            }
            if ($item->variant) {
                $item->variant->restoreStock($item->quantity);
            }
        }

        return true;
    }

    /**
     * Get the total quantity of items in the order.
     */
    public function getTotalQuantityAttribute(): int
    {
        return $this->items()->sum('quantity');
    }

    /**
     * Scope for orders with a specific status.
     */
    public function scopeWithStatus($query, string $status)
    {
        return $query->where('status', $status);
    }

    /**
     * Scope for paid orders.
     */
    public function scopePaid($query)
    {
        return $query->where('payment_status', 'paid');
    }

    /**
     * Scope for pending orders.
     */
    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }

    /**
     * Scope for recent orders.
     */
    public function scopeRecent($query, int $days = 30)
    {
        return $query->where('created_at', '>=', now()->subDays($days));
    }
}