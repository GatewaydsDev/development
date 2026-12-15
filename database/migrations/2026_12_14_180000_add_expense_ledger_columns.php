<?php

use App\Models\Expense;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('expenses', function (Blueprint $table): void {
            $table->string('expense_number', 32)->nullable()->unique();
            $table->date('expense_date')->nullable();
            $table->date('due_date')->nullable();
            $table->string('vendor_name')->nullable();
            $table->string('payment_method', 40)->nullable();
            $table->foreignId('project_id')->nullable()->constrained()->nullOnDelete();
            $table->string('department_or_project')->nullable();
            $table->string('approval_status', 32)->default('Approved');
            $table->string('payment_status', 32)->default('Unpaid');
            $table->boolean('is_recurring')->default(false);
            $table->string('billing_cycle', 32)->nullable();
            $table->date('next_billing_date')->nullable();

            $table->index(['expense_date', 'payment_status']);
            $table->index('department_or_project');
        });

        $sequences = [];

        DB::table('expenses')->orderBy('id')->lazy()->each(function (object $row) use (&$sequences): void {
            $year = substr((string) $row->spent_on, 0, 4);
            $year = preg_match('/^\d{4}$/', $year) === 1 ? $year : '2026';
            $sequences[$year] = ($sequences[$year] ?? 0) + 1;
            $paid = (float) DB::table('expense_payments')->where('expense_id', $row->id)->where('status', 'paid')->sum('amount');
            $scheduled = (float) DB::table('expense_payments')->where('expense_id', $row->id)->where('status', 'scheduled')->sum('amount');
            $method = DB::table('expense_payments')->where('expense_id', $row->id)->orderBy('id')->value('method');
            $due = DB::table('expense_payments')->where('expense_id', $row->id)->orderBy('due_on')->value('due_on');
            $amount = (float) $row->amount;
            $paymentStatus = $amount > 0 && $paid + 0.009 >= $amount
                ? 'Paid'
                : ($scheduled > 0 ? 'Scheduled' : 'Unpaid');

            DB::table('expenses')->where('id', $row->id)->update([
                'expense_number' => sprintf('EXP-%s-%04d', $year, $sequences[$year]),
                'expense_date' => $row->spent_on,
                'due_date' => $due ?: $row->spent_on,
                'vendor_name' => $row->payee,
                'payment_method' => match ($method) {
                    'transfer' => 'ACH',
                    'check' => 'Check',
                    'cash' => 'Cash',
                    'other' => 'Reimbursement',
                    default => 'Corporate Card',
                },
                'department_or_project' => filled($row->group_name) ? $row->group_name : null,
                'approval_status' => 'Approved',
                'payment_status' => $paymentStatus,
                'is_recurring' => filled($row->recurring_frequency),
                'billing_cycle' => $row->recurring_frequency,
            ]);
        });

        Expense::query()->where('is_recurring', true)->orderBy('id')->each(function (Expense $expense): void {
            $expense->forceFill([
                'next_billing_date' => $expense->nextChargeOn()?->toDateString(),
            ])->save();
        });
    }

    public function down(): void
    {
        Schema::table('expenses', function (Blueprint $table): void {
            $table->dropIndex(['expense_date', 'payment_status']);
            $table->dropIndex(['department_or_project']);
            $table->dropConstrainedForeignId('project_id');
            $table->dropUnique(['expense_number']);
            $table->dropColumn([
                'expense_number',
                'expense_date',
                'due_date',
                'vendor_name',
                'payment_method',
                'department_or_project',
                'approval_status',
                'payment_status',
                'is_recurring',
                'billing_cycle',
                'next_billing_date',
            ]);
        });
    }
};
