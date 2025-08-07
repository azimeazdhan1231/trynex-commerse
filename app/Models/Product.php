<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Support\Str;

class Product extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'slug',
        'description',
        'short_description',
        'sku',
        'price',
        'sale_price',
        'stock_quantity',
        'min_stock_level',
        'manage_stock',
        'stock_status',
        'weight',
        'dimensions',
        'status',
        'is_featured',
        'is_digital',
        'gallery',
        'featured_image',
        'rating',
        'reviews_count',
        'views_count',
        'sales_count',
        'video_url',
        'tags',
        'brand',
        'model',
        'barcode',
        'available_from',
        'available_until',
        'meta_title',
        'meta_description',
        'meta_keywords',
        'seo_data',
    ];

    protected function casts(): array
    {
        return [
            'gallery' => 'json',
            'seo_data' => 'json',
            'price' => 'decimal:2',
            'sale_price' => 'decimal:2',
            'weight' => 'decimal:2',
            'rating' => 'decimal:2',
            'is_featured' => 'boolean',
            'is_digital' => 'boolean',
            'manage_stock' => 'boolean',
            'available_from' => 'date',
            'available_until' => 'date',
        ];
    }

    /**
     * Boot the model.
     */
    protected static function boot()
    {
        parent::boot();
        
        static::creating(function ($product) {
            if (empty($product->slug)) {
                $product->slug = Str::slug($product->name);
            }
            if (empty($product->sku)) {
                $product->sku = 'PRD-' . strtoupper(Str::random(8));
            }
        });

        static::updating(function ($product) {
            if ($product->isDirty('name') && empty($product->slug)) {
                $product->slug = Str::slug($product->name);
            }
        });
    }

    /**
     * Get the categories for the product.
     */
    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(Category::class, 'product_categories')
                    ->withPivot('is_primary')
                    ->withTimestamps();
    }

    /**
     * Get the primary category for the product.
     */
    public function primaryCategory()
    {
        return $this->categories()->wherePivot('is_primary', true)->first();
    }

    /**
     * Get the variants for the product.
     */
    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class);
    }

    /**
     * Get the active variants for the product.
     */
    public function activeVariants(): HasMany
    {
        return $this->hasMany(ProductVariant::class)->where('is_active', true);
    }

    /**
     * Get the default variant for the product.
     */
    public function defaultVariant()
    {
        return $this->variants()->where('is_default', true)->first();
    }

    /**
     * Get the images for the product.
     */
    public function images(): HasMany
    {
        return $this->hasMany(ProductImage::class)->orderBy('sort_order');
    }

    /**
     * Get the main images for the product.
     */
    public function mainImages(): HasMany
    {
        return $this->hasMany(ProductImage::class)
                    ->where('type', 'main')
                    ->orderBy('sort_order');
    }

    /**
     * Get the reviews for the product.
     */
    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    /**
     * Get the approved reviews for the product.
     */
    public function approvedReviews(): HasMany
    {
        return $this->hasMany(Review::class)
                    ->where('is_approved', true)
                    ->orderBy('created_at', 'desc');
    }

    /**
     * Get the cart items for the product.
     */
    public function cartItems(): HasMany
    {
        return $this->hasMany(CartItem::class);
    }

    /**
     * Get the order items for the product.
     */
    public function orderItems(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    /**
     * Get the wishlist items for the product.
     */
    public function wishlists(): HasMany
    {
        return $this->hasMany(Wishlist::class);
    }

    /**
     * Get the current price (sale price if available, otherwise regular price).
     */
    protected function currentPrice(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->sale_price ?? $this->price,
        );
    }

    /**
     * Check if the product is on sale.
     */
    protected function isOnSale(): Attribute
    {
        return Attribute::make(
            get: fn () => !is_null($this->sale_price) && $this->sale_price < $this->price,
        );
    }

    /**
     * Get the discount percentage.
     */
    protected function discountPercentage(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->is_on_sale 
                ? round((($this->price - $this->sale_price) / $this->price) * 100)
                : 0,
        );
    }

    /**
     * Check if the product is in stock.
     */
    protected function inStock(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->stock_status === 'in_stock' && 
                         (!$this->manage_stock || $this->stock_quantity > 0),
        );
    }

    /**
     * Check if the product is low in stock.
     */
    protected function lowStock(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->manage_stock && 
                         $this->stock_quantity <= $this->min_stock_level && 
                         $this->stock_quantity > 0,
        );
    }

    /**
     * Get the average rating.
     */
    public function getAverageRating(): float
    {
        return $this->approvedReviews()->avg('rating') ?? 0;
    }

    /**
     * Update the product rating and review count.
     */
    public function updateRatingAndReviewCount(): void
    {
        $this->update([
            'rating' => $this->getAverageRating(),
            'reviews_count' => $this->approvedReviews()->count(),
        ]);
    }

    /**
     * Increment the view count.
     */
    public function incrementViewCount(): void
    {
        $this->increment('views_count');
    }

    /**
     * Increment the sales count.
     */
    public function incrementSalesCount(int $quantity = 1): void
    {
        $this->increment('sales_count', $quantity);
    }

    /**
     * Reduce stock quantity.
     */
    public function reduceStock(int $quantity): bool
    {
        if (!$this->manage_stock) {
            return true;
        }

        if ($this->stock_quantity >= $quantity) {
            $this->decrement('stock_quantity', $quantity);
            
            // Update stock status if needed
            if ($this->stock_quantity <= 0) {
                $this->update(['stock_status' => 'out_of_stock']);
            }
            
            return true;
        }

        return false;
    }

    /**
     * Restore stock quantity.
     */
    public function restoreStock(int $quantity): void
    {
        if ($this->manage_stock) {
            $this->increment('stock_quantity', $quantity);
            
            // Update stock status if needed
            if ($this->stock_quantity > 0 && $this->stock_status === 'out_of_stock') {
                $this->update(['stock_status' => 'in_stock']);
            }
        }
    }

    /**
     * Scope for active products.
     */
    public function scopeActive($query)
    {
        return $query->where('status', 'active');
    }

    /**
     * Scope for featured products.
     */
    public function scopeFeatured($query)
    {
        return $query->where('is_featured', true);
    }

    /**
     * Scope for products in stock.
     */
    public function scopeInStock($query)
    {
        return $query->where('stock_status', 'in_stock')
                    ->where(function ($q) {
                        $q->where('manage_stock', false)
                          ->orWhere('stock_quantity', '>', 0);
                    });
    }

    /**
     * Scope for products on sale.
     */
    public function scopeOnSale($query)
    {
        return $query->whereNotNull('sale_price')
                    ->whereColumn('sale_price', '<', 'price');
    }
}