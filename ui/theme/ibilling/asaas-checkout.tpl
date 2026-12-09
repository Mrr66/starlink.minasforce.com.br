<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Pagamento da fatura #{$invoice['id']}</title>
    <style>{literal}
        *{box-sizing:border-box}body{margin:0;min-height:100vh;padding:20px;display:flex;align-items:center;justify-content:center;background:linear-gradient(135deg,#667eea,#764ba2);font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Arial,sans-serif;color:#273043}.card{width:100%;max-width:500px;background:#fff;border-radius:16px;overflow:hidden;box-shadow:0 20px 60px rgba(25,20,60,.3)}.head{padding:30px 22px;text-align:center;color:#fff;background:linear-gradient(135deg,#667eea,#764ba2)}h1{font-size:24px;margin:0 0 7px}.head p{margin:0;opacity:.9;font-size:14px}.body{padding:28px 20px}.info{background:#f7f8fb;border-radius:12px;padding:18px;margin-bottom:24px}.row{display:flex;justify-content:space-between;gap:20px;margin:0 0 12px;font-size:14px}.row:last-child{margin:0}.row strong{text-align:right}.value{font-size:19px;color:#667eea}.label{font-size:14px;margin:0 0 11px}.options{display:grid;grid-template-columns:1fr 1fr;gap:12px}.btn{display:flex;align-items:center;justify-content:center;gap:8px;text-decoration:none;color:#fff;padding:15px 12px;border-radius:9px;font-weight:700;background:linear-gradient(135deg,#667eea,#764ba2);transition:.2s}.btn:hover{transform:translateY(-2px);box-shadow:0 7px 18px rgba(102,126,234,.35)}.icon{font-size:20px}.foot{text-align:center;background:#f7f8fb;border-top:1px solid #e7e9ef;padding:18px;color:#8a8f9c;font-size:12px}@media(max-width:420px){body{padding:0;align-items:stretch}.card{max-width:none;border-radius:0;min-height:100vh}.body{padding:28px 18px}.options{grid-template-columns:1fr}}
    {/literal}</style>
</head>
<body>
<main class="card">
    <header class="head"><h1>Pagamento</h1><p>Escolha como deseja pagar</p></header>
    <section class="body">
        <div class="info">
            <div class="row"><span>Fatura</span><strong>#{$invoice['id']}</strong></div>
            <div class="row"><span>Vencimento</span><strong>{$due_date_br}</strong></div>
            <div class="row"><span>Valor</span><strong class="value">R$ {$amount_due_br}</strong></div>
        </div>
        <p class="label">Selecione a forma de pagamento</p>
        <div class="options">
            <a class="btn" href="{$_url}client/asaas_pix/{$invoice['id']}/token_{$checkout_token}"><span class="icon">▦</span> Pagar com PIX</a>
            <a class="btn" href="{$_url}client/asaas_boleto/{$invoice['id']}/token_{$checkout_token}"><span class="icon">▤</span> Pagar com boleto</a>
        </div>
    </section>
    <footer class="foot">Pagamento seguro com Minas Force Pay</footer>
</main>
</body>
</html>
