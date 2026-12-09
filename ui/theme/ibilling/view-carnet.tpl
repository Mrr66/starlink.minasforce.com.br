{include file="sections/header.tpl"}

<div class="row">
    <div class="col-md-12">
        <div class="panel panel-default">
            <div class="panel-heading">
                <h3 class="panel-title">Carnê #{$carnet['id']} - {$contact['account']}</h3>
            </div>
            <div class="panel-body">
                <div class="row">
                    <div class="col-md-8">
                        <p><strong>Descrição:</strong> {$carnet['description']}</p>
                        <p><strong>Parcelamento:</strong> {$carnet['installment_count']}x de {ib_money_format($carnet['installment_value'],$_c)}</p>
                        <p><strong>Total:</strong> {ib_money_format($carnet['total'],$_c)}</p>
                        {assign var=carnet_status value=$carnet['status']}
                        <p><strong>Situação:</strong>
                            <span class="label label-{if $carnet_status eq 'PENDING' || $carnet_status eq 'OVERDUE' || $carnet_status eq 'ERROR'}danger{elseif $carnet_status eq 'PAID' || $carnet_status eq 'RECEIVED' || $carnet_status eq 'CONFIRMED' || $carnet_status eq 'RECEIVED_IN_CASH'}primary{elseif $carnet_status eq 'PARTIALLY_PAID'}info{elseif $carnet_status eq 'CREATING' || $carnet_status eq 'REFUNDED'}warning{else}default{/if}">
                                {if $carnet_status eq 'PENDING'}Pendente
                                {elseif $carnet_status eq 'OVERDUE'}Vencido
                                {elseif $carnet_status eq 'PAID' || $carnet_status eq 'RECEIVED'}Pago
                                {elseif $carnet_status eq 'CONFIRMED'}Pago confirmado
                                {elseif $carnet_status eq 'RECEIVED_IN_CASH'}Pago em dinheiro
                                {elseif $carnet_status eq 'PARTIALLY_PAID'}Parcialmente pago
                                {elseif $carnet_status eq 'CANCELLED' || $carnet_status eq 'DELETED'}Cancelado
                                {elseif $carnet_status eq 'PARTIALLY_CANCELLED'}Parcialmente cancelado
                                {elseif $carnet_status eq 'CREATING'}Gerando
                                {elseif $carnet_status eq 'REFUNDED'}Estornado
                                {elseif $carnet_status eq 'ERROR'}Erro
                                {else}{$carnet_status}{/if}
                            </span>
                        </p>
                        {if $carnet['error_message'] neq ''}<div class="alert alert-danger">{$carnet['error_message']}</div>{/if}
                    </div>
                    <div class="col-md-4 text-right">
                        {if $carnet['asaas_installment_id'] neq ''}
                            <a href="{$_url}carnets/payment-book/{$carnet['id']}/" target="_blank" class="btn btn-success"><i class="fa fa-print"></i> Imprimir carnê</a>
                            <a href="{$_url}carnets/sync/{$carnet['id']}/" class="btn btn-primary"><i class="fa fa-refresh"></i> Atualizar</a>
                            {if $carnet['status'] neq 'CANCELLED' && $carnet['status'] neq 'PARTIALLY_CANCELLED' && $carnet['status'] neq 'PAID'}
                                <form method="post" action="{$_url}carnets/cancel/{$carnet['id']}/" style="display:inline" onsubmit="return confirm('Cancelar todas as parcelas pendentes e vencidas deste carnê no Asaas? Esta operação não poderá ser desfeita se todas as parcelas forem removidas.');">
                                    <button type="submit" class="btn btn-danger"><i class="fa fa-ban"></i> Cancelar carnê</button>
                                </form>
                            {/if}
                        {/if}
                    </div>
                </div>
                <hr>
                <table class="table table-bordered table-hover">
                    <thead>
                    <tr>
                        <th>Parcela</th>
                        <th>Vencimento</th>
                        <th>Valor</th>
                        <th>Situação</th>
                        <th>Baixa no sistema</th>
                        <th>Linha digitável</th>
                        <th class="text-right">Boleto</th>
                    </tr>
                    </thead>
                    <tbody>
                    {foreach $installments as $item}
                        <tr>
                            <td>{$item['installment_number']}/{$carnet['installment_count']}</td>
                            <td>{date($_c['df'], strtotime($item['due_date']))}</td>
                            <td>{ib_money_format($item['value'],$_c)}</td>
                            <td>
                                {assign var=item_status value=$item['status']}
                                <span class="label label-{if $item_status eq 'PENDING' || $item_status eq 'OVERDUE' || $item_status eq 'ERROR'}danger{elseif $item_status eq 'PAID' || $item_status eq 'RECEIVED' || $item_status eq 'CONFIRMED' || $item_status eq 'RECEIVED_IN_CASH'}primary{elseif $item_status eq 'PARTIALLY_PAID'}info{elseif $item_status eq 'CREATING' || $item_status eq 'REFUNDED'}warning{else}default{/if}">
                                    {if $item_status eq 'PENDING'}Pendente
                                    {elseif $item_status eq 'OVERDUE'}Vencido
                                    {elseif $item_status eq 'PAID' || $item_status eq 'RECEIVED'}Pago
                                    {elseif $item_status eq 'CONFIRMED'}Pago confirmado
                                    {elseif $item_status eq 'RECEIVED_IN_CASH'}Pago em dinheiro
                                    {elseif $item_status eq 'PARTIALLY_PAID'}Parcialmente pago
                                    {elseif $item_status eq 'CANCELLED' || $item_status eq 'DELETED'}Cancelado
                                    {elseif $item_status eq 'PARTIALLY_CANCELLED'}Parcialmente cancelado
                                    {elseif $item_status eq 'CREATING'}Gerando
                                    {elseif $item_status eq 'REFUNDED'}Estornado
                                    {elseif $item_status eq 'ERROR'}Erro
                                    {else}{$item_status}{/if}
                                </span>
                            </td>
                            <td>
                                {if $item['transaction_id'] gt 0}
                                    <a href="{$_url}transactions/manage/{$item['transaction_id']}/" class="label label-success">Fatura #{$item['invoice_id']} liquidada</a>
                                {elseif $item['settlement_error'] neq ''}
                                    <span class="label label-danger" title="{$item['settlement_error']}">Pendente de baixa</span>
                                {else}
                                    <span class="text-muted">Aguardando pagamento</span>
                                {/if}
                            </td>
                            <td style="font-family: monospace">{$item['identification_field']}</td>
                            <td class="text-right">
                                {if $item['bank_slip_url'] neq ''}<a href="{$item['bank_slip_url']}" target="_blank" class="btn btn-default btn-xs"><i class="fa fa-file-pdf-o"></i> Abrir</a>{/if}
                            </td>
                        </tr>
                    {foreachelse}
                        <tr><td colspan="7" class="text-center">As parcelas ainda não foram importadas do Asaas.</td></tr>
                    {/foreach}
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

{include file="sections/footer.tpl"}
