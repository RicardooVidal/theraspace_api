<?php

use App\Enums\PresenceEnum;
use App\Helpers\MigrationHelper;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        MigrationHelper::replaceEnumCheck('appointments', 'presence', array_column(PresenceEnum::cases(), 'value'));
    }

    public function down(): void
    {
        if (DB::table('appointments')->where('presence', 'pending_received')->exists()) {
            throw new RuntimeException('Existem consultas Pendente - recebido. Reclassifique-as antes de reverter a migration.');
        }

        MigrationHelper::replaceEnumCheck('appointments', 'presence', [
            'pending', 'present', 'present_to_receive', 'absent',
        ]);
    }
};
