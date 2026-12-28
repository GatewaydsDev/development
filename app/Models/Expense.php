<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Expense extends Model
{
    public const CATEGORIES = [
        'course' => 'Course',
        'supplies' => 'Supplies',
        'travel' => 'Travel',
        'software' => 'Software',
        'insurance' => 'Insurance',
        'equipment' => 'Equipment',
        'other' => 'Other',
    ];

    public const FREQUENCIES = [
        'weekly' => 'Weekly',
        'monthly' => 'Monthly',
        'quarterly' => 'Every 3 months',
        'yearly' => 'Yearly',
    ];

    public const PAYMENT_METHODS = [
        'Corporate Card',
        'ACH',
        'Check',
        'Cash',
        'Reimbursement',
    ];

    public const APPROVAL_STATUSES = [
        'Draft',
        'Submitted',
        'Approved',
        'Rejected',
        'Reimbursed',
    ];

    public const PAYMENT_STATUSES = [
        'Paid',
        'Unpaid',
        'Scheduled',
    ];

    public const ALLOCATIONS = [
        'Overhead',
        'Training',
    ];

    protected $fillable = [
        'user_id',
        'person_name',
        'spent_on',
        'payee',
        'description',
        'category',
        'group_name',
        'amount',
        'tax_amount',
        'address',
        'recurring_frequency',
        'recurring_starts_on',
        'recurring_ends_on',
        'notes',
        'receipt_path',
        'receipt_name',
        'expense_number',
        'expense_date',
        'due_date',
        'vendor_name',
        'payment_method',
        'project_id',
        'department_or_project',
        'approval_status',
        'payment_status',
        'is_recurring',
        'billing_cycle',
        'next_billing_date',
    ];

    protected function casts(): array
    {
        return [
            'spent_on' => 'date',
            'amount' => 'decimal:2',
            'tax_amount' => 'decimal:2',
            'recurring_starts_on' => 'date',
            'recurring_ends_on' => 'date',
            'expense_date' => 'date',
            'due_date' => 'date',
            'is_recurring' => 'boolean',
            'next_billing_date' => 'date',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public static function nextNumber(int $year): string
    {
        $prefix = 'EXP-'.$year.'-';
        $latest = static::query()
            ->where('expense_number', 'like', $prefix.'%')
            ->lockForUpdate()
            ->orderByDesc('expense_number')
            ->value('expense_number');
        $sequence = 1;

        if (is_string($latest) && preg_match('/(\d+)$/', $latest, $matches) === 1) {
            $sequence = ((int) $matches[1]) + 1;
        }

        return $prefix.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT);
    }

    public function syncLedgerState(): void
    {
        $paid = (float) $this->payments()->where('status', 'paid')->sum('amount');
        $scheduled = (float) $this->payments()->where('status', 'scheduled')->sum('amount');
        $amount = (float) $this->amount;
        $paymentStatus = $amount > 0 && $paid + 0.009 >= $amount
            ? 'Paid'
            : ($scheduled > 0 ? 'Scheduled' : 'Unpaid');
        $approval = $this->approval_status ?: 'Submitted';

        if ($paymentStatus === 'Paid' && $approval === 'Submitted') {
            $approval = 'Approved';
        }

        $this->forceFill([
            'expense_date' => $this->spent_on,
            'vendor_name' => $this->payee,
            'is_recurring' => filled($this->recurring_frequency),
            'billing_cycle' => $this->recurring_frequency,
            'next_billing_date' => $this->nextChargeOn()?->toDateString(),
            'payment_status' => $paymentStatus,
            'approval_status' => $approval,
            'due_date' => $this->due_date ?: $this->payments()->orderBy('due_on')->value('due_on') ?: $this->spent_on,
        ])->save();
    }

    public function monthlyCommitment(): float
    {
        if (! $this->is_recurring && ! $this->recurring_frequency) {
            return 0;
        }

        if ($this->nextChargeOn() === null) {
            return 0;
        }

        $amount = (float) $this->amount;

        return match ($this->billing_cycle ?: $this->recurring_frequency) {
            'weekly' => $amount * 52 / 12,
            'quarterly' => $amount / 3,
            'yearly' => $amount / 12,
            default => $amount,
        };
    }

    /** The next charge date on or after today, or null when not recurring or already ended. */
    public function nextChargeOn(?CarbonInterface $from = null): ?CarbonImmutable
    {
        if (! $this->recurring_frequency || ! $this->recurring_starts_on) {
            return null;
        }

        $from = CarbonImmutable::parse($from ?? now())->startOfDay();
        $start = CarbonImmutable::parse($this->recurring_starts_on)->startOfDay();
        $step = 0;
        $next = $start;

        // Counting from the first date keeps the day of the month (clamped to short months).
        while ($next->lt($from) && $step < 5000) {
            $step++;
            $next = match ($this->recurring_frequency) {
                'weekly' => $start->addWeeks($step),
                'quarterly' => $start->addMonthsNoOverflow(3 * $step),
                'yearly' => $start->addYearsNoOverflow($step),
                default => $start->addMonthsNoOverflow($step),
            };
        }

        if ($this->recurring_ends_on && $next->gt($this->recurring_ends_on)) {
            return null;
        }

        return $next;
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(ExpensePayment::class)->orderBy('due_on')->orderBy('id');
    }
}
