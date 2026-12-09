{include file="sections/header.tpl"}

<div class="row">
    <div class="col-md-12">
        <div class="panel panel-default">
            <div class="panel-heading">
                <h3 class="panel-title">Carnês</h3>
            </div>
            <div class="panel-body">
                <div class="clearfix" style="margin-bottom: 15px">
                    <a href="{$_url}carnets/add/" class="btn btn-primary pull-right"><i class="fa fa-plus"></i> Adicionar carnê</a>
                </div>
                {if !$asaas_configured}
                    <div class="alert alert-warning"><strong>{$asaas_configuration_message}</strong> Verifique em Configurações &gt; Gateways de pagamento.</div>
                {/if}
                <table class="table table-bordered table-hover sys_table footable">
                    <thead>
                    <tr>
                        <th>#</th>
                        <th>Cliente</th>
                        <th>Descrição</th>
                        <th>Parcelas</th>
                        <th>Valor mensal</th>
                        <th>Total</th>
                        <th>Primeiro vencimento</th>
                        <th>Situação</th>
                        <th class="text-right">Gerenciar</th>
                    </tr>
                    </thead>
                    <tbody>
                    {foreach $carnets as $carnet}
                        <tr>
                            <td>{$carnet['id']}</td>
                            <td>{$carnet['customer_name']}</td>
                            <td>{$carnet['description']}</td>
                            <td>{$carnet['installment_count']}x</td>
                            <td>{ib_money_format($carnet['installment_value'],$_c)}</td>
                            <td>{ib_money_format($carnet['total'],$_c)}</td>
                            <td>{date($_c['df'], strtotime($carnet['first_due_date']))}</td>
                            <td>
                                {assign var=carnet_status value=$carnet['status']}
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
                            </td>
                            <td class="text-right">
                                <a href="{$_url}carnets/view/{$carnet['id']}/" class="btn btn-primary btn-xs"><i class="fa fa-search"></i> Ver</a>
                                {if $carnet['asaas_installment_id'] neq ''}
                                    <a href="{$_url}carnets/payment-book/{$carnet['id']}/" target="_blank" class="btn btn-success btn-xs"><i class="fa fa-print"></i> Imprimir</a>
                                {/if}
                                {if $carnet['asaas_installment_id'] neq '' && $carnet['status'] neq 'CANCELLED' && $carnet['status'] neq 'PARTIALLY_CANCELLED' && $carnet['status'] neq 'PAID'}
                                    <form method="post" action="{$_url}carnets/cancel/{$carnet['id']}/" style="display:inline" onsubmit="return confirm('Cancelar todas as parcelas pendentes e vencidas deste carnê no Asaas? Esta operação não poderá ser desfeita se todas as parcelas forem removidas.');">
                                        <button type="submit" class="btn btn-danger btn-xs"><i class="fa fa-ban"></i> Cancelar</button>
                                    </form>
                                {/if}
                            </td>
                        </tr>
                    {foreachelse}
                        <tr><td colspan="9" class="text-center">Nenhum carnê foi gerado.</td></tr>
                    {/foreach}
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

{include file="sections/footer.tpl"}
