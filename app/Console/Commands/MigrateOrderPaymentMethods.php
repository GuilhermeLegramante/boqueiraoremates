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
            $ascii = \Illuminate\Support\Str::ascii(mb_strtolower(trim($value), 'UTF-8'));
            $collapsed = preg_replace('/\s+/', ' ', trim($ascii));

            return mb_strtoupper($collapsed ?? '', 'UTF-8');
        };

        // Chave normalizada (sem acento/minúscula) => nome canônico para criar/buscar em payment_methods
        $aliases = [
            'ticket'         => 'BOLETO',
            'boleto'         => 'BOLETO',
            'deposit'        => 'DEPÓSITO',
            'deposito'       => 'DEPÓSITO',
            'transfer'       => 'TRANSFERÊNCIA',
            'transferencia'  => 'TRANSFERÊNCIA',
            'pix'            => 'PIX',
            'dinheiro'       => 'DINHEIRO',
            'cheque'         => 'CHEQUE',
            'cartao'         => 'CARTÃO',
            'mapa do remate' => 'MAPA DO REMATE',
        ];

        $columns = [
            'entry_first_parcel_business'  => 'entry_first_parcel_business_id',
            'entry_first_parcel_comission' => 'entry_first_parcel_comission_id',
            'output_first_parcel_comission' => 'output_first_parcel_comission_id',
        ];

        $isDryRun = (bool) $this->option('dry-run');

        // 1. Carrega métodos já cadastrados indexados pela chave normalizada
        $existingByKey = [];
        foreach (\Illuminate\Support\Facades\DB::table('payment_methods')->select('id', 'name')->get() as $pm) {
            $key = $normalize((string) $pm->name);
            if ($key !== '') {
                $existingByKey[$key] ??= (int) $pm->id;
            }
        }

        // 2. Garante que os nomes canônicos existam em payment_methods (sem inserir chaves em inglês)
        foreach (array_unique(array_values($aliases)) as $displayName) {
            $key = $normalize($displayName);

            if (! isset($existingByKey[$key])) {
                if (! $isDryRun) {
                    $id = \Illuminate\Support\Facades\DB::table('payment_methods')->insertGetId([
                        'name'       => $displayName,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                    $existingByKey[$key] = (int) $id;
                } else {
                    $existingByKey[$key] = -1;
                }

                $this->line("Criado payment_method: {$displayName}");
            }
        }

        // 3. Atualiza orders em lotes
        $unmapped = [];
        $updatedRows = 0;

        \Illuminate\Support\Facades\DB::table('orders')
            ->select(array_merge(['id'], array_keys($columns), array_values($columns)))
            ->orderBy('id')
            ->chunkById(500, function ($orders) use ($columns, $aliases, $normalize, $isDryRun, &$existingByKey, &$unmapped, &$updatedRows) {
                foreach ($orders as $order) {
                    $updates = [];

                    foreach ($columns as $oldCol => $newCol) {
                        $raw = $order->{$oldCol};
                        if ($raw === null || trim((string) $raw) === '') {
                            continue;
                        }

                        $rawKey = $normalize((string) $raw);
                        $targetDisplay = $aliases[$rawKey] ?? trim((string) $raw);
                        $targetKey = $normalize($targetDisplay);

                        $pmId = $existingByKey[$targetKey] ?? null;

                        if ($pmId === null) {
                            $unmapped[$oldCol][(string) $raw] = ($unmapped[$oldCol][(string) $raw] ?? 0) + 1;
                            continue;
                        }

                        if (! $isDryRun && $pmId > 0 && (int) ($order->{$newCol} ?? 0) !== $pmId) {
                            $updates[$newCol] = $pmId;
                        } elseif ($isDryRun && (int) ($order->{$newCol} ?? 0) !== $pmId) {
                            $updates[$newCol] = $pmId;
                        }
                    }

                    if ($updates !== []) {
                        if (! $isDryRun) {
                            \Illuminate\Support\Facades\DB::table('orders')
                                ->where('id', $order->id)
                                ->update($updates);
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
