{include file="sections/header.tpl"}

<div class="row">
    <div class="col-md-8 col-md-offset-2">
        <div class="panel panel-default">
            <div class="panel-heading"><h3 class="panel-title">Adicionar carnê</h3></div>
            <div class="panel-body">
                {if !$asaas_configured}
                    <div class="alert alert-danger"><strong>{$asaas_configuration_message}</strong> Verifique em Configurações &gt; Gateways de pagamento.</div>
                {/if}
                <form method="post" action="{$_url}carnets/create/" id="carnet-create-form" novalidate>
                    <div class="form-group">
                        <label for="userid">Cliente</label>
                        <select name="userid" id="userid" class="form-control" required>
                            <option value="">Selecione...</option>
                            {foreach $contacts as $contact}
                                <option value="{$contact['id']}">{$contact['account']} {if $contact['document'] neq ''}- {$contact['document']}{/if}</option>
                            {/foreach}
                        </select>
                        <span class="help-block">O cliente precisa possuir CPF/CNPJ cadastrado.</span>
                    </div>
                    <div class="form-group">
                        <label for="description">Descrição</label>
                        <input type="text" name="description" id="description" class="form-control" placeholder="Ex.: Materiais de acabamento - Pedido 123" required>
                    </div>
                    <div class="row">
                        <div class="col-md-4">
                            <div class="form-group">
                                <label for="installment_count">Quantidade de parcelas</label>
                                <input type="number" name="installment_count" id="installment_count" class="form-control" value="12" min="2" max="180" required>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="form-group">
                                <label for="installment_value">Valor de cada parcela</label>
                                <input type="text" name="installment_value" id="installment_value" class="form-control" placeholder="100,00" required>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="form-group">
                                <label for="first_due_date">Primeiro vencimento</label>
                                <input type="date" name="first_due_date" id="first_due_date" class="form-control" value="{$first_due_date}" required>
                            </div>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6">
                            <div class="form-group">
                                <label for="fine">Multa após o vencimento (%)</label>
                                <input type="number" step="0.01" min="0" name="fine" id="fine" class="form-control" value="2.00">
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-group">
                                <label for="interest">Juros ao mês (%)</label>
                                <input type="number" step="0.01" min="0" name="interest" id="interest" class="form-control" value="0.00">
                            </div>
                        </div>
                    </div>
                    <div class="alert alert-info">
                        O Asaas criará todas as parcelas e registrará os boletos. Confira cliente, valor e vencimento antes de continuar.
                    </div>
                    <button type="button" id="generate-carnet" class="btn btn-primary" {if !$asaas_configured}disabled{/if}><i class="fa fa-check"></i> Gerar carnê</button>
                    <a href="{$_url}carnets/list/" class="btn btn-default">Cancelar</a>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    var button = document.getElementById('generate-carnet');
    var form = document.getElementById('carnet-create-form');
    if (!button || !form) return;

    button.addEventListener('click', function () {
        button.disabled = true;
        button.innerHTML = '<i class="fa fa-spinner fa-spin"></i> Gerando...';
        form.submit();
    });
})();
</script>

{include file="sections/footer.tpl"}
