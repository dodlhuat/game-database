<?php

use App\Models\EmailTemplate;
use App\Support\EnumColumn;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Terms 1.4 rules:
 * - late fee per started week overdue; what the balance cannot cover becomes
 *   a token debt that blocks borrowing until it is settled
 * - a notified reservation holds a free copy for a limited number of days
 * - a token purchase can be withdrawn while its whole package is unused
 * - registration confirms the minimum age of 18
 */
return new class extends Migration
{
    private const TYPES = ['BORROW', 'DEPOSIT_BLOCK', 'DEPOSIT_RELEASE', 'DEPOSIT_FORFEIT', 'PURCHASE', 'ADMIN_ADJUSTMENT', 'BONUS_GRANT', 'BONUS_EXPIRE', 'REFUND', 'EXTENSION', 'RESERVATION'];

    private const OLD_RESERVATION_BODY = '<p>Das Spiel <strong>{game}</strong> ist jetzt wieder verfügbar.</p><p>Bitte leihe es aus, bevor jemand anderes zugreift.</p>';

    private const NEW_RESERVATION_BODY = '<p>Das Spiel <strong>{game}</strong> ist jetzt wieder verfügbar.</p><p>Wir halten es bis <strong>{deadline}</strong> für dich zurück. Leihst du es bis dahin nicht aus, verfällt deine Reservierung und das Spiel geht an das nächste Mitglied.</p>';

    public function up(): void
    {
        Schema::table('loan_settings', function (Blueprint $table) {
            $table->unsignedInteger('late_fee_tokens')->default(3)->after('reservation_cost');
            $table->unsignedInteger('reservation_hold_days')->default(7)->after('late_fee_tokens');
        });

        Schema::table('loans', function (Blueprint $table) {
            $table->unsignedSmallInteger('late_fee_weeks')->default(0)->after('due_date');
        });

        Schema::table('package_loans', function (Blueprint $table) {
            $table->unsignedSmallInteger('late_fee_weeks')->default(0)->after('due_date');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->unsignedInteger('token_debt')->default(0)->after('tokens_blocked');
            $table->timestamp('age_confirmed_at')->nullable()->after('terms_version');
        });

        Schema::table('token_lots', function (Blueprint $table) {
            $table->foreignId('token_purchase_id')->nullable()->after('user_id')->constrained()->nullOnDelete();
        });

        Schema::table('token_purchases', function (Blueprint $table) {
            $table->timestamp('withdrawn_at')->nullable()->after('captured_at');
        });

        EnumColumn::allow('token_transactions', 'type', [...self::TYPES, 'LATE_FEE', 'WITHDRAWAL']);

        // Only a template nobody has edited yet gets the deadline
        EmailTemplate::where('key', 'reservation_available')
            ->where('body', self::OLD_RESERVATION_BODY)
            ->update(['body' => self::NEW_RESERVATION_BODY]);
    }

    public function down(): void
    {
        EmailTemplate::where('key', 'reservation_available')
            ->where('body', self::NEW_RESERVATION_BODY)
            ->update(['body' => self::OLD_RESERVATION_BODY]);

        DB::table('token_transactions')->whereIn('type', ['LATE_FEE', 'WITHDRAWAL'])->update(['type' => 'ADMIN_ADJUSTMENT']);
        EnumColumn::allow('token_transactions', 'type', self::TYPES);

        Schema::table('token_purchases', function (Blueprint $table) {
            $table->dropColumn('withdrawn_at');
        });

        Schema::table('token_lots', function (Blueprint $table) {
            $table->dropConstrainedForeignId('token_purchase_id');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['token_debt', 'age_confirmed_at']);
        });

        Schema::table('package_loans', function (Blueprint $table) {
            $table->dropColumn('late_fee_weeks');
        });

        Schema::table('loans', function (Blueprint $table) {
            $table->dropColumn('late_fee_weeks');
        });

        Schema::table('loan_settings', function (Blueprint $table) {
            $table->dropColumn(['late_fee_tokens', 'reservation_hold_days']);
        });
    }
};
