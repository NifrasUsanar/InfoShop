<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;
use App\Helpers\Pos;
use App\Traits\Userstamps;
use Illuminate\Support\Str;

class Contact extends Model
{
    use HasFactory;
    use SoftDeletes;
    use Userstamps;
    use LogsActivity;

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('contact')
            ->logOnly([
                'name', 'email', 'phone', 'address', 'balance',
                'loyalty_points', 'type', 'whatsapp',
            ])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->setDescriptionForEvent(fn(string $eventName) => "Contact has been {$eventName}");
    }

    protected $fillable = [
        'name',
        'email',
        'phone',
        'address',
        'balance',
        'loyalty_points',
        'type',   // Type of contact: customer or vendor
        'whatsapp',
        'public_token',
        'sync_id',
        'master_id',
        'meta_data',
    ];

    protected $casts = [
        'meta_data' => 'array',
    ];

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($contact) {
            if (empty($contact->public_token)) {
                $contact->public_token = Str::random(40);
            }

            // A counter creates its own customers while the master cannot be
            // reached. Such a contact keeps an id of its own - the ids of the
            // master stay the master's - and a sync id, so the master can
            // recognise it. It waits for the master: the moment the master
            // confirmed it is empty.
            //
            // A customer the counter took over from the master is not created
            // here but written in by the pull, so it keeps the master's id.
            if (Pos::isClient()) {
                if (empty($contact->sync_id)) {
                    $contact->sync_id = (string) Str::uuid();
                }

                $contact->id = Pos::nextLocalId();
                $contact->synced_at = null;

                return;
            }

            // The master owns its customers: they are in its books the moment
            // they are written down, so there is nothing waiting for anyone.
            if ($contact->synced_at === null) {
                $contact->synced_at = now();
            }
        });

        static::updated(function ($contact) {
            if (! Pos::isClient()) {
                return;
            }

            // Only the fields the master keeps make a contact dirty. The
            // balance and the loyalty points are the counter's own bookkeeping
            // until the sales have gone up, so they are nobody's business
            // but the counter's.
            if (! $contact->wasChanged(self::REPLICATED_FIELDS)) {
                return;
            }

            // A customer the counter took over from the master gets a sync id of
            // its own, so the master can recognise it from now on.
            if (empty($contact->sync_id)) {
                $contact->sync_id = (string) Str::uuid();
            }

            // The contact waits for the master again. The pull leaves it
            // alone until the change has gone up.
            $contact->synced_at = null;
            $contact->saveQuietly();
        });
    }

    /**
     * The fields the master keeps for a customer.
     *
     * These are the fields a change of which has to go up to the master.
     *
     * @var array<int, string>
     */
    public const REPLICATED_FIELDS = ['name', 'email', 'phone', 'whatsapp', 'address', 'type', 'meta_data'];


    // $customers = Contact::customers()->get();
    public function scopeCustomers($query)
    {
        return $query->where('type', 'customer');
    }

    // Contact::vendors()->get();
    public function scopeVendors($query)
    {
        return $query->where('type', 'vendor');
    }

    public function incrementBalance($amount, $user)
    {
        $this->increment('balance', $amount);
    }

    public function quotations() {
        return $this->hasMany(Quotation::class);
    }
}
