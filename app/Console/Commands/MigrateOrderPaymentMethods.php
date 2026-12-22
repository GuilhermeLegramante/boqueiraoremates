<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class MigrateOrderPaymentMethods extends Command
{
    protected $signature = 'orders:migrate-payment-methods {--dry-run}';
    protected $description = 'Converte valores antigos de forma de pagamento em orders para payment_methods.id';

    public function handle(): int
    {
        $normalize = function (string $value): string {
            $value = mb_strtolower(trim($value), 'UTF-8');
            $ascii = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value);
            $clean = $ascii !== false ? $ascii : $value;

            return preg_replace('/\s+/', ' ', mb_strtoupper(trim($clean), 'UTF-8'));
        };

        // Chave normalizada (sem acento/minúscula) => nome de exibição desejado para criar se não existir
        $map = [
            'ticket' => 'BOLETO',
            'boleto' => 'BOLETO',
            'deposit' => 'DEPÓSITO',
            'deposito' => 'DEPÓSITO',
            'transfer' => 'TRANSFERÊNCIA',
            'transferencia' => 'TRANSFERÊNCIA',
            'pix' => 'PIX',
            'dinheiro' => 'DINHEIRO',
            'cheque' => 'CHEQUE',
            'cartao' => 'CARTÃO',
            'mapa do remate' => 'MAPA DO REMATE',
        ];

        $columns = [
            'entry_first_parcel_business' => 'entry_first_parcel_business_id',
            'entry_first_parcel_comission' => 'entry_first_parcel_comission_id',
            'output_first_parcel_comission' => 'output_first_parcel_comission_id',
        ];

        // 1. Carrega métodos já cadastrados indexados pela chave normalizada
        $existingByKey = [];
        foreach (DB::table('payment_methods')->select('id', 'name')->get() as $pm) {
            $key = $normalize($pm->name);
            $existingByKey[$key] ??= $pm->id;
        }

        // 2. Garante que os nomes canônicos do mapa existam em payment_methods
        foreach ($map as $rawKey => $displayName) {
            $key = $normalize($displayName);

            if (! isset($existingByKey[$key])) {
                if (! $this->option('dry-run')) {
                    $id = DB::table('payment_methods')->insertGetId([
                        'name' => $displayName,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                    $existingByKey[$key] = $id;
                } else {
                    $existingByKey[$key] = -1; // placeholder apenas para o dry-run
                }

                $this->line("Criado payment_method: {$displayName}");
            }
        }

        // 3. Atualiza orders em lotes
        $unmapped = [];
        $updatedRows = 0;

        DB::table('orders')
            ->select(array_merge(['id'], array_keys($columns)))
            ->orderBy('id')
            ->chunkById(500, function ($orders) use ($columns, $map, $normalize, &$existingByKey, &$unmapped, &$updatedRows) {
                foreach ($orders as $order) {
                    $updates = [];

                    foreach ($columns as $oldCol => $newCol) {
                        $raw = $order->{$oldCol};
                        if ($raw === null || trim((string) $raw) === '') {
                            continue;
                        }

                        $rawKey = $normalize((string) $raw);
                        $targetDisplay = $map[$rawKey] ?? trim((string) $raw);
                        $targetKey = $normalize($targetDisplay);

                        if (! isset($existingByKey[$targetKey])) {
                            $unmapped[$oldCol][$raw] = ($unmapped[$oldCol][$raw] ?? 0) + 1;
                            continue;
                        }

                        $updates[$newCol] = $existingByKey[$targetKey];
                    }

                    if ($updates !== []) {
                        if (! $this->option('dry-run')) {
                            DB::table('orders')->where('id', $order->id)->update($updates);
                        }
                        $updatedRows++;
                    }
                }
            });

        $this->info("Pedidos processados com atualização: {$updatedRows}");

        if ($unmapped !== []) {
            $this->warn('Valores não mapeados encontrados:');
            foreach ($unmapped as $col => $values) {
                foreach ($values as $val => $count) {
                    $this->line("  - {$col}: \"{$val}\" ({$count})");
                }
            }
        }

        return self::SUCCESS;
    }
}
