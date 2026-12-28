<table class="table" style="table-layout: fixed; width: 100%;">
    <colgroup>
        <col style="width: 148px">
        <col style="width: 344px">
        <col style="width: 153px">
        <col style="width: 128px">
        <col style="width: 196px">
        <col style="width: 128px">
    </colgroup>
    <thead>
        <tr>
            <th class="table-header" colspan="6"><span style="color:#FFF">Documentação - Saída (envio para o
                    Vendedor)</span>
            </th>
        </tr>
    </thead>
    <tbody>
        <tr>
            <td style="width: 10%;" class="table-0pky">
                <strong>Contratos:</strong>
                @if ($order->without_contract)
                    DISPENSADO
                @else
                    {{ $order->output_contracts ? 'OK' : ' ' }}
                @endif
            </td>
            <td style="width: 10%;" class="table-0pky">
                <strong>NP:</strong>
                @if ($order->without_contract)
                    DISPENSADO
                @else
                    {{ $order->output_promissory ? 'OK' : ' ' }}
                @endif
            </td>
            <td style="width: 15%;" class="table-0pky">
                <strong>Cópia do Reg.:</strong>
                @if ($order->without_contract)
                    DISPENSADO
                @else
                    {{ $order->output_register_copy ? 'OK' : ' ' }}
                @endif
            </td>
            <td class="table-0pky" style="width: 20%;">
                <strong>Pcla 01 do Negócio:</strong>
                {{ $order->output_first_parcel_comission_label }}
            </td>
        </tr>
        <tr>
            <td colspan="2" class="table-0pky"><strong>Data de envio:</strong>
                @isset($order->output_sending_documentation_date)
                    {{ date('d/m/Y', strtotime($order->output_sending_documentation_date)) }}
                @endisset
            </td>
            <td colspan="4" class="table-0pky"><strong>Forma de envio:</strong>
                @isset($order->outputSendingDocsMethod)
                    {{ $order->outputSendingDocsMethod->name }}
                @endisset
            </td>
        </tr>
        <tr>
            <td style="width: 20%;" class="table-0pky">
                <strong>Liberado para embarque:</strong> {{ $order->able_to_loading ? 'SIM' : ' ' }}
            </td>
            <td style="width: 20%;" class="table-0pky">
                <strong>Data da liberação:</strong>
                @isset($order->able_to_loading_date)
                    {{ date('d/m/Y', strtotime($order->able_to_loading_date)) }}
                @endisset
            </td>
        </tr>
        <tr>
            <td class="table-fymr">Obs</td>
            <td class="table-0pky" colspan="5">
                {{ $order->output_documentation_note }}
            </td>
        </tr>
    </tbody>
</table>
