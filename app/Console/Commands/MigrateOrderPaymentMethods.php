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
        $map = [
            'ticket' => 'BOLETO',
            'boleto' => 'BOLETO',
            'deposit' => 'DEPÓSITO',
            'deposito' => 'DEPÓSITO',
            'depósito' => 'DEPÓSITO',
            'transfer' => 'TRANSFERÊNCIA',
            'transferencia' => 'TRANSFERÊNCIA',
            'transferência' => 'TRANSFERÊNCIA',
            'pix' => 'PIX',
            'dinheiro' => 'DINHEIRO',
            'cheque' => 'CHEQUE',
            'cartao' => 'CARTÃO',
            'cartão' => 'CARTÃO',
            'mapa do remate' => 'MAPA DO REMATE',
        ];

        $columns = [
            'entry_first_parcel_business' => 'entry_first_parcel_business_id',
            'entry_first_parcel_comission' => 'entry_first_parcel_comission_id',
            'output_first_parcel_comission' => 'output_first_parcel_comission_id',
        ];

        // 1. Garante que todos os nomes canônicos existam em payment_methods
        $canonicalNames = array_values(array_unique($map));
        $existing = DB::table('payment_methods')
            ->pluck('id', 'name')
            ->mapWithKeys(fn($id, $name) => [mb_strtoupper(trim($name), 'UTF-8') => $id]);

        foreach ($canonicalNames as $name) {
            if (! isset($existing[$name])) {
                if (! $this->option('dry-run')) {
                    $id = DB::table('payment_methods')->insertGetId([
                        'name' => $name,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                    $existing[$name] = $id;
                }
                $this->line("Criado payment_method: {$name}");
            }
        }

        // 2. Atualiza orders em lotes
        $unmapped = [];
        $updatedRows = 0;

        DB::table('orders')
            ->select(array_merge(['id'], array_keys($columns)))
            ->orderBy('id')
            ->chunkById(500, function ($orders) use ($columns, $map, &$existing, &$unmapped, &$updatedRows) {
                foreach ($orders as $order) {
                    $updates = [];

                    foreach ($columns as $oldCol => $newCol) {
                        $raw = $order->{$oldCol};
                        if ($raw === null || trim((string) $raw) === '') {
                            continue;
                        }

                        $key = mb_strtolower(trim((string) $raw), 'UTF-8');
                        $targetName = $map[$key] ?? mb_strtoupper(trim((string) $raw), 'UTF-8');

                        if (! isset($existing[$targetName])) {
                            $unmapped[$oldCol][$raw] = ($unmapped[$oldCol][$raw] ?? 0) + 1;
                            continue;
                        }

                        $updates[$newCol] = $existing[$targetName];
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
