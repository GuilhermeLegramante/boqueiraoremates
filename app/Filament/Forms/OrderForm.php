<?php

namespace App\Filament\Forms;

use App\Forms\Components\BuyerParcelsDetails;
use App\Forms\Components\ParcelsDetails;
use App\Forms\Components\SellerParcelsDetails;
use App\Models\Event;
use App\Models\Order;
use App\Utils\ParcelsVerification;
use Closure;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DatePicker;
use Filament\Tables\Actions\Action;
use Filament\Forms\Components\Fieldset;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Auth;

class OrderForm
{
    public static int $multiplier = 1;

    public static function form(): array
    {
        return [
            Section::make('Dados da Fatura de Venda / OS')
                ->description(
                    fn(string $operation): string => $operation === 'create' || $operation === 'edit' ? 'Informe os campos solicitados' : ''
                )
                ->collapsible()
                ->schema([
                    Select::make('order_status_id')
                        ->label('Status da OS')
                        ->preload()
                        ->searchable()
                        ->live()
                        ->relationship(name: 'status', titleAttribute: 'name')
                        ->required()
                        ->createOptionForm(OrderStatusForm::form()),
                    self::getService(),
                    self::getBusiness(),
                    self::getBuyerInvoicing(),
                    self::getSellerInvoicing(),
                    self::getEntry(),
                    self::getOutput(),
                    DatePicker::make('closing_date')
                        ->label('Data de Encerramento da OS'),

                ])
                ->columns(2)
        ];
    }

    private static function getService(): Fieldset
    {
        return Fieldset::make('Serviço')
            ->schema([
                TextInput::make('number')
                    ->afterStateHydrated(function (TextInput $component, $state, string $operation) {
                        if ($operation === 'create') {
                            $lastOrder = Order::orderByRaw('CAST(number AS DECIMAL(10,2)) DESC')->first();

                            if ($lastOrder && is_numeric($lastOrder->number)) {
                                $nextNumber = floor((float) $lastOrder->number); // Arredonda pra baixo
                                $component->state((string) ($nextNumber + 1)); // Próximo inteiro
                            } else {
                                $component->state('1');
                            }
                        }
                    })
                    ->required()
                    ->label('Número')
                    ->rule('regex:/^\d+(\.\d+)?$/') // Permite "4", "3.1", "10.25", etc.
                    ->validationMessages([
                        'regex' => 'O número deve ser um inteiro ou decimal (ex: 3 ou 3.1).',
                    ]),
                DatePicker::make('base_date')
                    ->afterStateHydrated(function (DatePicker $component, $state, string $operation) {
                        if ($operation === 'create') {
                            $component->state(now()->format('Y-m-d'));
                        }
                    })
                    ->afterStateUpdated(function (DatePicker $component, $state, string $operation, Set $set) {
                        // $set('due_day', now()->format('d'));
                    })
                    ->live()
                    ->required()
                    ->label('Data da Negociação'),
                Select::make('event_id')
                    ->label(__('fields.event'))
                    ->required()
                    ->searchable()
                    ->preload()
                    ->live()
                    // ->disabledOn('edit')
                    ->relationship(name: 'event', titleAttribute: 'name')
                    ->createOptionForm(EventForm::form())
                    ->afterStateUpdated(function (Get $get, Set $set) {
                        $userId = Auth::id();

                        // if (!in_array($userId, [1, 2, 7])) { // Meu Id, do Zé e do Rafael
                        $event = \App\Models\Event::find($get('event_id'));
                        if (isset($event->multiplier)) {
                            $set('multiplier', $event->multiplier);
                        }
                        // }
                    })
                    ->columnSpanFull(),
                Select::make('seller_id')
                    ->label(__('fields.seller'))
                    // ->disabledOn('edit')
                    ->required()
                    ->preload()
                    ->relationship(name: 'seller', titleAttribute: 'name')
                    ->createOptionForm(ClientForm::form())
                    ->columnSpanFull(),
            ]);
    }

    private static function getBusiness(): Fieldset
    {
        return Fieldset::make('Negócio')
            ->schema([
                Select::make('buyer_id')
                    ->label(__('fields.buyer'))
                    // ->disabledOn('edit')
                    ->required()
                    ->preload()
                    ->searchable()
                    ->relationship(name: 'buyer', titleAttribute: 'name')
                    ->createOptionForm(ClientForm::form())
                    ->columnSpanFull(),
                Select::make('animal_id')
                    ->label(__('fields.animal'))
                    // ->disabledOn('edit')
                    ->required()
                    ->preload()
                    ->searchable()
                    ->relationship(name: 'animal', titleAttribute: 'name')
                    ->createOptionForm(AnimalForm::form())
                    ->columnSpan(5),
                TextInput::make('batch')
                    ->label(__('fields.batch'))
                    ->numeric(),
                TextInput::make('original_parcel')
                    ->prefix('R$')
                    ->numeric()
                    ->live()
                    ->debounce(1000)
                    ->columnSpan(2)
                    ->label('Parcela de Venda')
                    ->afterStateUpdated(function (Get $get, Set $set) {
                        $grossValue = floatval($get('original_parcel')) * floatval($get('multiplier'));
                        $set('gross_value', $grossValue);
                    }),
                TextInput::make('multiplier')
                    // ->disabledOn('edit')
                    ->label(__('fields.multiplier'))
                    ->live()
                    ->reactive()
                    ->columnSpan(1)
                    ->debounce(600)
                    ->afterStateUpdated(function (Get $get, Set $set) {
                        // Calcula o valor bruto
                        $grossValue = floatval($get('parcel_value')) * floatval($get('multiplier'));
                        $set('gross_value', $grossValue);
                    })
                    ->rules([
                        fn(Get $get): Closure => function (string $attribute, $value, Closure $fail) use ($get) {
                            // if ($get('multiplier') != null && !ParcelsVerification::checkIfPaymentWaySumIsInAccordingWithMultiplier($get('payment_way_id'), $get('multiplier'))) {
                            //     $fail('O multiplicador não está de acordo com a forma de pagamento.');
                            // }
                        },
                    ])
                    ->numeric(),
                TextInput::make('gross_value')
                    ->readOnly()
                    ->reactive()
                    ->columnSpan(3)
                    ->prefix('R$')
                    ->numeric()
                    ->label(__('fields.gross_value')),
                Select::make('payment_way_id')
                    ->label('Forma de Pagamento')
                    // ->disabledOn('edit')
                    ->preload()
                    ->searchable()
                    ->live()
                    ->relationship(name: 'paymentWay', titleAttribute: 'name')
                    ->createOptionForm(PaymentWayForm::form())
                    ->afterStateUpdated(function (Get $get, Set $set) {
                        $set('parcel_value', null);
                        $set('first_parcel_value', null);
                        // $set('multiplier', ParcelsVerification::getMultiplier($get('payment_way_id')));
                    })
                    ->columnSpan(2),
                TextInput::make('discount_percentage')
                    ->label('Desconto')
                    // ->disabledOn('edit')
                    ->live()
                    ->debounce(600)
                    ->afterStateUpdated(function (Get $get, Set $set) {
                        // Calcula o Valor Líquido
                        $netValue = floatval($get('gross_value')) - (floatval($get('gross_value')) * floatval($get('discount_percentage'))) / 100;
                        $set('net_value', $netValue);

                        // Atualiza o valor da parcela 
                        $parcelsQuantity = ParcelsVerification::getMultiplier($get('payment_way_id'));
                        $parcelValue = $netValue / $parcelsQuantity;
                        $set('parcel_value', number_format((float)$parcelValue, 2, '.', ''));

                        // Atualiza o valor da entrada
                        $firstParcelValue = ParcelsVerification::getFirstParcelValue($get('payment_way_id'), $get('parcel_value'));
                        $set('first_parcel_value', number_format((float)$firstParcelValue, 2, '.', ''));
                    })
                    ->suffix('%')
                    ->numeric(),
                TextInput::make('net_value')
                    // ->readOnly()
                    ->live()
                    ->prefix('R$')
                    ->columnSpan(3)
                    ->numeric()
                    ->debounce(600)
                    ->afterStateUpdated(function (Get $get, Set $set) {
                        $percentage = 100 - (floatval($get('net_value')) * 100) / floatval($get('gross_value'));
                        $set('discount_percentage', number_format((float)$percentage, 2, '.', ''));
                    })
                    ->label(__('fields.net_value')),
                TextInput::make('parcel_value')
                    // ->disabledOn('edit')
                    ->prefix('R$')
                    ->numeric()
                    ->live()
                    ->debounce(1000)
                    ->columnSpan(2)
                    ->label('Parcela de Compra')
                    ->afterStateUpdated(function (Get $get, Set $set) {
                        $firstParcelValue = ParcelsVerification::getFirstParcelValue($get('payment_way_id'), $get('parcel_value'));
                        $set('first_parcel_value', $firstParcelValue);

                        // $grossValue = floatval($get('parcel_value')) * floatval($get('multiplier'));
                        // $set('gross_value', $grossValue);
                    }),

                TextInput::make('first_parcel_value')
                    ->prefix('R$')
                    ->numeric()
                    ->live()
                    ->debounce(600)
                    ->columnSpan(2)
                    ->label('Valor da Entrada')
                    ->afterStateUpdated(function (Get $get, Set $set, $state) {
                        $entryValue = floatval($state);
                        // Usa net_value se estiver preenchido e > 0; senão usa gross_value
                        $totalValue = floatval($get('net_value')) > 0
                            ? floatval($get('net_value'))
                            : floatval($get('gross_value'));

                        $paymentWay = \App\Models\PaymentWay::find($get('payment_way_id'));
                        if (!$paymentWay || $totalValue <= 0) {
                            return;
                        }

                        // Separa a forma de pagamento (ex: "1+10" -> ['1', '10'])
                        $values = explode('+', $paymentWay->name);
                        $remainingParcels = 0;

                        // Soma apenas as parcelas após a entrada (índice 1 em diante)
                        for ($i = 1; $i < count($values); $i++) {
                            $remainingParcels += intval($values[$i]);
                        }

                        if ($remainingParcels > 0) {
                            $remainingAmount = max(0, $totalValue - $entryValue);
                            $newParcelValue = $remainingAmount / $remainingParcels;
                            $set('parcel_value', number_format($newParcelValue, 2, '.', ''));
                        }
                    }),

                // TextInput::make('due_day')
                //     ->label('Dia do Venc.')
                //     ->afterStateHydrated(function (Get $get, Set $set) {
                //         if ($get('base_date') != null) {
                //             $date = explode('-', $get('base_date'));
                //             $set('due_day', $date[2]);
                //         }
                //     })
                //     ->minValue(1)
                //     ->maxValue(28)
                //     ->live()
                //     ->columnSpan(1)
                //     ->numeric(),
                DatePicker::make('first_due_date')
                    ->columnSpan(2)
                    ->live()
                    ->label('1° Vencimento')
                    ->afterStateHydrated(function (Get $get, Set $set) {
                        if ($get('base_date') != null) {
                            $set('first_due_date', $get('base_date'));
                        }
                    }),

                // Tipo de Venda
                // - ANIMAL INTEIRO
                // - COTA ( quando selecionar cota dar a opção de digitar a porcentagem )
                // - DIREITO DE USO ( quando selecionar Direito de Uso dar a opção de digitar a porcentagem )
                // - COBERTURA ( quando selecionar Cobertura dar a opção de digitar a quantidade)
                Select::make('sale_type')
                    ->label('Tipo de Venda')
                    ->options([
                        'animal_inteiro' => 'O Animal',
                        'cota' => 'Cota',
                        'direito_de_uso' => 'Direito de Uso',
                        'cobertura' => 'Cobertura',
                        'barriga' => 'Barriga',
                        'embriao' => 'Embrião',
                    ])
                    ->live()
                    ->afterStateUpdated(function (Get $get, Set $set) {
                        if ($get('sale_type') === 'cota' || $get('sale_type') === 'direito_de_uso') {
                            $set('sale_type_percentage', null);
                        } else {
                            $set('sale_type_quantity', null);
                        }
                    })
                    ->columnSpan(2),

                TextInput::make('sale_type_percentage')
                    ->label('Porcentagem')
                    ->live()
                    ->debounce(600)
                    ->suffix('%')
                    ->numeric()
                    ->visible(fn(Get $get): bool => in_array($get('sale_type'), ['cota', 'direito_de_uso'])),

                TextInput::make('sale_type_quantity')
                    ->label('Quantidade')
                    ->live()
                    ->debounce(600)
                    ->numeric()
                    ->visible(fn(Get $get): bool => $get('sale_type') === 'cobertura' || $get('sale_type') === 'barriga' || $get('sale_type') === 'embriao'),

                Textarea::make('business_note')
                    ->label('Observação')
                    ->rows(8)
                    ->columnSpanFull(),

                ParcelsDetails::make('parcels_details')
                    ->label('')
                    ->live()
                    ->columnSpanFull()
                    ->visible(fn(Get $get, string $operation): bool => ($get('gross_value') != null)),
            ])->columns(6);
    }

    private static function getBuyerInvoicing(): Fieldset
    {
        return Fieldset::make('Faturamento pelo Comprador')
            ->schema([
                TextInput::make('buyer_commission')
                    ->label('Comissão')
                    // ->disabledOn('edit')
                    ->live()
                    ->debounce(600)
                    ->afterStateUpdated(function (Get $get, Set $set) {
                        $buyerComissionValue = (floatval($get('gross_value')) * floatval($get('buyer_commission'))) / 100;
                        $set('buyer_comission_value', $buyerComissionValue);
                    })
                    ->suffix('%')
                    ->numeric(),
                TextInput::make('buyer_comission_value')
                    // ->readOnly()
                    ->afterStateUpdated(function (Get $get, Set $set) {
                        $buyerCommission = (floatval($get('buyer_comission_value')) * 100) / floatval($get('gross_value'));
                        $set('buyer_commission', $buyerCommission);
                    })
                    ->debounce(1000)
                    ->live()
                    ->columnSpan(3)
                    ->numeric()
                    ->label('Valor da Comissão'),
                TextInput::make('buyer_due_day')
                    ->label('Dia do Venc.')
                    // ->disabledOn('edit')
                    ->live()
                    ->columnSpan(1)
                    ->numeric(),
                TextInput::make('buyer_commission_installments_number')
                    ->label('N° de Parcelas')
                    // ->disabledOn('edit')
                    ->live()
                    ->columnSpan(1)
                    ->numeric(),
                BuyerParcelsDetails::make('buyer_parcels_details')
                    ->label('')
                    ->live()
                    ->columnSpanFull()
                    ->visible(fn(Get $get, string $operation): bool => ($get('buyer_commission_installments_number') != null)),
            ])->columns(6);
    }

    private static function getSellerInvoicing(): Fieldset
    {
        return Fieldset::make('Faturamento pelo Vendedor')
            ->schema([
                TextInput::make('seller_commission')
                    ->label('Comissão')
                    // ->disabledOn('edit')
                    ->live()
                    ->debounce(600)
                    ->afterStateUpdated(function (Get $get, Set $set) {
                        $sellerComissionValue = (floatval($get('gross_value')) * floatval($get('seller_commission'))) / 100;
                        $set('seller_comission_value', $sellerComissionValue);
                    })
                    ->suffix('%')
                    ->numeric(),
                TextInput::make('seller_comission_value')
                    ->afterStateUpdated(function (Get $get, Set $set) {
                        $sellerCommission = (floatval($get('seller_comission_value')) * 100) / floatval($get('gross_value'));
                        $set('seller_commission', $sellerCommission);
                    })
                    ->live()
                    ->debounce(1000)
                    ->columnSpan(3)
                    ->numeric()
                    ->label('Valor da Comissão'),
                TextInput::make('seller_due_day')
                    ->label('Dia do Venc.')
                    // ->disabledOn('edit')
                    ->live()
                    ->columnSpan(1)
                    ->numeric(),
                TextInput::make('seller_commission_installments_number')
                    ->label('N° de Parcelas')
                    // ->disabledOn('edit')
                    ->live()
                    ->columnSpan(1)
                    ->numeric(),
                SellerParcelsDetails::make('seller_parcels_details')
                    ->label('')
                    ->live()
                    ->columnSpanFull()
                    ->visible(fn(Get $get, string $operation): bool => ($get('seller_commission_installments_number') != null)),
            ])->columns(6);
    }

    private static function getEntry(): Fieldset
    {
        return Fieldset::make('Documentação - envio para assinaturas (Comprador/Vendedor/Testemunhas)')
            ->schema([
                Toggle::make('without_contract')
                    ->label('Contrato Dispensado')
                    ->helperText('Mantém o vínculo/snapshot interno, mas trata a Fatura de Venda/OS como "contrato dispensado" e oculta 1ª e 2ª via.')
                    ->inline(false)
                    ->columnSpan(6),

                Checkbox::make('entry_contracts')
                    ->label('Contratos'),

                Checkbox::make('entry_promissory')
                    ->label('NP'),

                Checkbox::make('entry_comission_promissory')
                    ->label('NP da Comissão'),
                    
                Checkbox::make('entry_register_copy')
                    ->label('Cópia do Regulamento'),

                // Select::make('entry_first_parcel_business')
                //     ->label('Parcela 01 do Negócio')
                //     ->columnSpan(2)
                //     ->options([
                //         'ticket' => 'Boleto',
                //         'deposit' => 'Depósito',
                //         'transfer' => 'Transferência',
                //         'pix' => 'Pix',
                //         'dinheiro' => 'Dinheiro',
                //         'cheque' => 'Cheque',
                //         'cartao' => 'Cartão',
                //     ]),

                // Select::make('entry_first_parcel_comission')
                //     ->label('Parcela 01 da Comissão')
                //     ->columnSpan(2)
                //     ->options([
                //         'ticket' => 'Boleto',
                //         'deposit' => 'Depósito',
                //         'transfer' => 'Transferência',
                //         'pix' => 'Pix',
                //         'dinheiro' => 'Dinheiro',
                //         'cheque' => 'Cheque',
                //         'cartao' => 'Cartão',
                //     ]),

                self::paymentMethodSelect('entry_first_parcel_business_id', 'entryFirstParcelBusinessPaymentMethod', 'entry_first_parcel_business', 'Parcela 01 do Negócio'),
                self::paymentMethodSelect('entry_first_parcel_comission_id', 'entryFirstParcelCommissionPaymentMethod', 'entry_first_parcel_comission', 'Parcela 01 da Comissão'),

                DatePicker::make('entry_buyer_sending_documentation_date')
                    ->label('Data de envio da Documentação'),
                Select::make('entry_sending_docs_method_id')
                    ->label('Forma de Envio da Documentação')
                    ->preload()
                    ->searchable()
                    ->relationship(name: 'entrySendingDocsMethod', titleAttribute: 'name')
                    ->createOptionForm(SendingDocsMethodForm::form()),
                DatePicker::make('entry_contract_return_date')
                    ->label('Assinatura do Comprador'),
                DatePicker::make('entry_seller_signature_date')
                    ->label('Assinatura do Vendedor'),
                DatePicker::make('entry_witness_signature_date')
                    ->label('Assinatura da Testemunha'),
                Toggle::make('able_to_exam')
                    ->inline(false)
                    ->label('Liberado para exame'),
                DatePicker::make('able_to_exam_date')
                    ->label('Data da liberação para exame'),
                Textarea::make('entry_documentation_note')
                    ->columnSpanFull()
                    ->label('Observação')
            ])->columns(4);
    }

    private static function getOutput(): Fieldset
    {
        return Fieldset::make('Documentação - Saída (Envio para o Vendedor)')
            ->schema([
                Checkbox::make('output_contracts')
                    ->columnSpan(2)
                    ->label('Contratos'),
                Checkbox::make('output_promissory')
                    ->columnSpan(2)
                    ->label('NP'),
                Checkbox::make('output_comission_promissory')
                    ->label('NP da Comissão'),
                Checkbox::make('output_register_copy')
                    ->columnSpan(2)
                    ->label('Cópia do Regulamento'),
                DatePicker::make('output_first_parcel_date')
                    ->columnSpan(2)
                    ->label('Data da Parcela 01'),

                // Select::make('output_first_parcel_comission')
                //     ->label('Parcela 01 do Negócio')
                //     ->columnSpan(2)
                //     ->options([
                //         'BOLETO' => 'Boleto',
                //         'DEPÓSITO' => 'Depósito',
                //         'TRANSFERÊNCIA' => 'Transferência',
                //         'PIX' => 'Pix',
                //         'DINHEIRO' => 'Dinheiro',
                //         'CHEQUE' => 'Cheque',
                //         'CARTÃO' => 'Cartão',
                //         'MAPA DO REMATE' => 'Mapa do Remate',
                //     ]),

                self::paymentMethodSelect('output_first_parcel_comission_id', 'outputFirstParcelCommissionPaymentMethod', 'output_first_parcel_comission', 'Parcela 01 do Negócio'),

                DatePicker::make('output_sending_documentation_date')
                    ->columnSpan(3)
                    ->label('Data de envio do processo físico'),
                Select::make('output_sending_docs_method_id')
                    ->label('Forma de Envio da Documentação')
                    ->preload()
                    ->searchable()
                    ->relationship(name: 'outputSendingDocsMethod', titleAttribute: 'name')
                    ->createOptionForm(SendingDocsMethodForm::form())
                    ->columnSpan(3),
                Toggle::make('able_to_loading')
                    ->columnSpan(3)
                    ->inline(false)
                    ->label('Liberado para embarque'),

                DatePicker::make('able_to_loading_date')
                    ->columnSpan(3)
                    ->label('Data da liberação para embarque'),

                Textarea::make('output_documentation_note')
                    ->columnSpanFull()
                    ->label('Observação'),

                Textarea::make('contract_note')
                    ->label('Observação p/ Contrato')
                    ->hint('Essa observação será exibida no contrato.')
                    ->rows(8)
                    ->columnSpanFull(),
            ])->columns(6);
    }

    private static function formatLegacyPaymentMethod(?string $value): ?string
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        $map = [
            'ticket' => 'Boleto',
            'deposit' => 'Depósito',
            'transfer' => 'Transferência',
            'pix' => 'Pix',
            'dinheiro' => 'Dinheiro',
            'cheque' => 'Cheque',
            'cartao' => 'Cartão',
            'BOLETO' => 'Boleto',
            'DEPÓSITO' => 'Depósito',
            'TRANSFERÊNCIA' => 'Transferência',
            'PIX' => 'Pix',
            'DINHEIRO' => 'Dinheiro',
            'CHEQUE' => 'Cheque',
            'CARTÃO' => 'Cartão',
            'MAPA DO REMATE' => 'Mapa do Remate',
        ];

        return $map[trim($value)] ?? $value;
    }

    private static function paymentMethodSelect(
        string $name,
        string $relationship,
        string $legacyColumn,
        string $label,
        int $columnSpan = 2,
    ): Select {
        return Select::make($name)
            ->label($label)
            ->columnSpan($columnSpan)
            ->preload()
            ->searchable()
            ->relationship(name: $relationship, titleAttribute: 'name')
            ->getOptionLabelFromRecordUsing(fn($record) => mb_strtoupper((string) $record->name, 'UTF-8'))
            ->createOptionForm([
                TextInput::make('name')
                    ->label('Nome')
                    ->required()
                    ->maxLength(255)
                    ->extraInputAttributes(['style' => 'text-transform: uppercase'])
                    ->dehydrateStateUsing(fn(?string $state): ?string => $state !== null ? mb_strtoupper(trim($state), 'UTF-8') : null),
            ])
            ->hint(function (?Order $record, Get $get) use ($name, $legacyColumn): ?string {
                if (filled($get($name)) || ! $record) {
                    return null;
                }

                $legacy = self::formatLegacyPaymentMethod($record->{$legacyColumn} ?? null);

                return $legacy ? 'Anterior: ' . mb_strtoupper($legacy, 'UTF-8') : null;
            })
            ->placeholder(function (?Order $record) use ($legacyColumn): string {
                $legacy = self::formatLegacyPaymentMethod($record->{$legacyColumn} ?? null);

                return $legacy ? 'Anterior: ' . mb_strtoupper($legacy, 'UTF-8') : 'Selecione uma opção';
            });
    }
}
