<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AllowMultiplePaymentsPerHospedagem extends Migration
{
    public function up()
    {
        /*
         * Remove qualquer índice UNIQUE que contenha hospedagem_id.
         * O nome pode variar entre bancos: instalações antigas podem ter
         * o índice chamado apenas "hospedagem_id".
         */
        $indexes = DB::select(
            "SHOW INDEX FROM pagamento WHERE Column_name = ?",
            ['hospedagem_id']
        );

        $hasRegularIndex = false;

        foreach ($indexes as $index) {
            if ((int) $index->Non_unique === 0 && $index->Key_name !== 'PRIMARY') {
                $sql = 'ALTER TABLE ' . DB::getQueryGrammar()->wrapTable('pagamento')
                    . ' DROP INDEX ' . DB::getQueryGrammar()->wrap($index->Key_name);
                DB::statement($sql);
                continue;
            }

            if ((int) $index->Non_unique === 1) {
                $hasRegularIndex = true;
            }
        }

        if (!$hasRegularIndex) {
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

        $indexes = DB::select(
            "SHOW INDEX FROM pagamento WHERE Column_name = ?",
            ['hospedagem_id']
        );

        foreach ($indexes as $index) {
            if ((int) $index->Non_unique === 1 && $index->Key_name !== 'PRIMARY') {
                $sql = 'ALTER TABLE ' . DB::getQueryGrammar()->wrapTable('pagamento')
                    . ' DROP INDEX ' . DB::getQueryGrammar()->wrap($index->Key_name);
                DB::statement($sql);
            }
        }

        Schema::table('pagamento', function (Blueprint $table) {
            $table->unique('hospedagem_id');
        });
    }
}
