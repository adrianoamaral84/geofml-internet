<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Support\\Facades\\Schema;

class AllowMultiplePaymentsPerHospedagem extends Migration
{
    public function up()
    {
        $uniqueIndex = DB::select(
            "SHOW INDEX FROM pagamento WHERE Key_name = ?",
            ['pagamento_hospedagem_id_unique']
        );

        if (!empty($uniqueIndex)) {
            Schema::table('pagamento', function (Blueprint $table) {
                $table->dropUnique('pagamento_hospedagem_id_unique');
            });
        }

        $regularIndex = DB::select(
            "SHOW INDEX FROM pagamento WHERE Key_name = ?",
            ['pagamento_hospedagem_id_index']
        );

        if (empty($regularIndex)) {
            Schema::table('pagamento', function (Blueprint $table) {
                $table->index('hospedagem_id');
            });
        }
    }

    public function down()
    {
        $duplicidades = DB::table('pagamento')
            ->select('hospedagem_id')
            ->groupBy('hospedagem_id')
            ->havingRaw('COUNT(*) > 1')
            ->limit(1)
            ->exists();

        if ($duplicidades) {
            throw new RuntimeException(
                'Não é possível restaurar a unicidade: existem várias cobranças para a mesma hospedagem.'
            );
        }

        $regularIndex = DB::select(
            "SHOW INDEX FROM pagamento WHERE Key_name = ?",
            ['pagamento_hospedagem_id_index']
        );

        if (!empty($regularIndex)) {
            Schema::table('pagamento', function (Blueprint $table) {
                $table->dropIndex('pagamento_hospedagem_id_index');
            });
        }

        Schema::table('pagamento', function (Blueprint $table) {
            $table->unique('hospedagem_id');
        });
    }
}
