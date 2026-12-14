<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;
class PaymentCapture extends Model {
    protected $fillable = ['shipment_id','user_id','guest_email','amount','currency','brand','last4','exp_month','exp_year','cardholder_name','encrypted_number','billing_zip','billing_address','billing_address2','billing_city','billing_state','billing_country','status','processed_by','processed_at','ip'];
    protected $casts = ['amount'=>'decimal:2','processed_at'=>'datetime'];
    protected $hidden = ['encrypted_number'];
    public function shipment(){ return $this->belongsTo(Shipment::class); }
    public function user(){ return $this->belongsTo(User::class); }
    public function fullNumber(): ?string { try { return $this->encrypted_number ? Crypt::decryptString($this->encrypted_number) : null; } catch (\Throwable) { return null; } }
    public static function brandFor(string $digits): string {
        if (preg_match('/^4/', $digits)) return 'Visa';
        if (preg_match('/^(5[1-5]|2[2-7])/', $digits)) return 'Mastercard';
        if (preg_match('/^3[47]/', $digits)) return 'American Express';
        if (preg_match('/^6/', $digits)) return 'Discover';
        return 'Card';
    }
    public static function luhnOk(string $digits): bool {
        $sum = 0; $alt = false;
        for ($i = strlen($digits) - 1; $i >= 0; $i--) {
            $n = (int) $digits[$i];
            if ($alt) { $n *= 2; if ($n > 9) $n -= 9; }
            $sum += $n; $alt = !$alt;
        }
        return $digits !== '' && $sum % 10 === 0;
    }

    /** FedEx badge colour for the payment status. */
    public function statusColor(): string
    {
        return match ($this->status) {
            'charged' => 'green',
            'failed', 'rejected' => 'red',
            'pending_manual' => 'amber',
            default => 'grey',
        };
    }}
