<?php

require_once 'application/plugins/whatsapp/whatsApp.php';

$action = isset($routes[1]) && $routes[1] !== '' ? $routes[1] : 'list';

if ($action !== 'webhook') {
    _auth();
}

function carnets_schema()
{
    ORM::execute("CREATE TABLE IF NOT EXISTS `sys_carnets` (
        `id` int(11) NOT NULL AUTO_INCREMENT,
        `userid` int(11) NOT NULL,
        `asaas_customer_id` varchar(80) NOT NULL DEFAULT '',
        `asaas_installment_id` varchar(80) NOT NULL DEFAULT '',
        `description` varchar(500) NOT NULL DEFAULT '',
        `installment_count` int(11) NOT NULL DEFAULT 0,
        `installment_value` decimal(18,2) NOT NULL DEFAULT 0.00,
        `total` decimal(18,2) NOT NULL DEFAULT 0.00,
        `first_due_date` date DEFAULT NULL,
        `status` varchar(40) NOT NULL DEFAULT 'PENDING',
        `error_message` text NULL,
        `created_at` datetime NOT NULL,
        `updated_at` datetime NOT NULL,
        PRIMARY KEY (`id`),
        KEY `userid` (`userid`),
        KEY `asaas_installment_id` (`asaas_installment_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8");

    ORM::execute("CREATE TABLE IF NOT EXISTS `sys_carnet_installments` (
        `id` int(11) NOT NULL AUTO_INCREMENT,
        `carnet_id` int(11) NOT NULL,
        `asaas_payment_id` varchar(80) NOT NULL,
        `installment_number` int(11) NOT NULL DEFAULT 0,
        `due_date` date DEFAULT NULL,
        `value` decimal(18,2) NOT NULL DEFAULT 0.00,
        `status` varchar(40) NOT NULL DEFAULT 'PENDING',
        `identification_field` varchar(100) NOT NULL DEFAULT '',
        `barcode` varchar(100) NOT NULL DEFAULT '',
        `bank_slip_url` text NULL,
        `invoice_url` text NULL,
        `paid_at` datetime DEFAULT NULL,
        `invoice_id` int(11) DEFAULT NULL,
        `transaction_id` int(11) DEFAULT NULL,
        `credited_at` datetime DEFAULT NULL,
        `settlement_error` varchar(500) NOT NULL DEFAULT '',
        `updated_at` datetime NOT NULL,
        PRIMARY KEY (`id`),
        UNIQUE KEY `asaas_payment_id` (`asaas_payment_id`),
        KEY `carnet_id` (`carnet_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8");

    $columns = array(
        'invoice_id' => "int(11) DEFAULT NULL",
        'transaction_id' => "int(11) DEFAULT NULL",
        'credited_at' => "datetime DEFAULT NULL",
        'settlement_error' => "varchar(500) NOT NULL DEFAULT ''"
    );
    foreach ($columns as $name => $definition) {
        $column = ORM::for_table('sys_carnet_installments')
            ->raw_query("SHOW COLUMNS FROM `sys_carnet_installments` LIKE ?", array($name))
            ->find_one();
        if (!$column) {
            ORM::execute("ALTER TABLE `sys_carnet_installments` ADD COLUMN `$name` $definition");
        }
    }
}

function asaas_base_url()
{
    $gateway = asaas_gateway();
    return $gateway && strtolower($gateway['mode']) === 'live'
        ? 'https://api.asaas.com/v3'
        : 'https://api-sandbox.asaas.com/v3';
}

function asaas_gateway()
{
    static $gateway = null;
    static $loaded = false;
    if (!$loaded) {
        // Prefer the newest complete and active record. This also protects old
        // installations where the gateway may have been inserted more than once.
        $gateway = ORM::for_table('sys_pg')
            ->where('processor', 'asaas')
            ->where('status', 'Active')
            ->where_not_equal('value', '')
            ->where_not_equal('c1', '')
            ->order_by_desc('id')
            ->find_one();
        if (!$gateway) {
            $gateway = ORM::for_table('sys_pg')
                ->where('processor', 'asaas')
                ->order_by_desc('id')
                ->find_one();
        }
        $loaded = true;
    }
    return $gateway;
}

function asaas_configuration_message()
{
    $gateway = asaas_gateway();
    if (!$gateway) return 'O gateway Asaas ainda não foi criado.';
    if ($gateway['status'] !== 'Active') return 'O gateway Asaas está configurado como Inativo.';
    if (trim($gateway['value']) === '') return 'A chave da API do Asaas não foi cadastrada.';
    if (trim($gateway['c1']) === '') return 'O token do webhook do Asaas não foi cadastrado.';
    return '';
}

function asaas_is_configured()
{
    $gateway = asaas_gateway();
    return $gateway
        && $gateway['status'] === 'Active'
        && trim($gateway['value']) !== ''
        && trim($gateway['c1']) !== '';
}

function asaas_request($method, $path, $payload = null, $raw = false, $idempotency_key = '')
{
    if (!asaas_is_configured()) {
        throw new Exception('Ative e configure o Asaas em Configurações > Gateways de pagamento.');
    }

    $gateway = asaas_gateway();

    $ch = curl_init(asaas_base_url() . $path);
    $headers = array(
        'accept: application/json',
        'access_token: ' . $gateway['value'],
        'User-Agent: TrevoDoAcabamento/1.0'
    );

    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_CUSTOMREQUEST, strtoupper($method));
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 15);
    curl_setopt($ch, CURLOPT_TIMEOUT, 60);
    if ($idempotency_key !== '') {
        $headers[] = 'asaas-idempotency-key: ' . $idempotency_key;
    }

    if ($payload !== null) {
        $headers[] = 'content-type: application/json';
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
    }

    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    $body = curl_exec($ch);
    $curl_error = curl_error($ch);
    $http_code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $content_type = (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
    curl_close($ch);

    if ($body === false || $curl_error !== '') {
        throw new Exception('Falha de comunicação com o Asaas: ' . $curl_error);
    }

    if ($raw && $http_code >= 200 && $http_code < 300) {
        return array('body' => $body, 'content_type' => $content_type);
    }

    $decoded = json_decode($body, true);
    if ($http_code < 200 || $http_code >= 300) {
        $message = 'O Asaas recusou a operação.';
        if (isset($decoded['errors']) && is_array($decoded['errors'])) {
            $messages = array();
            foreach ($decoded['errors'] as $error) {
                if (!empty($error['description'])) $messages[] = $error['description'];
            }
            if ($messages) $message = implode(' ', $messages);
        }
        throw new Exception($message);
    }

    if (!is_array($decoded)) {
        throw new Exception('Resposta inválida recebida do Asaas.');
    }

    return $decoded;
}

function carnets_digits($value)
{
    return preg_replace('/\D+/', '', (string) $value);
}

function carnets_amount($value)
{
    $value = trim((string) $value);
    if (strpos($value, ',') !== false) {
        $value = str_replace('.', '', $value);
        $value = str_replace(',', '.', $value);
    }
    return round((float) $value, 2);
}

function carnets_installment_payments($installment_id)
{
    $payments = array();
    $offset = 0;
    $limit = 100;

    do {
        $response = asaas_request(
            'GET',
            '/installments/' . rawurlencode($installment_id) . '/payments?limit=' . $limit . '&offset=' . $offset
        );
        $page = isset($response['data']) && is_array($response['data']) ? $response['data'] : array();
        $payments = array_merge($payments, $page);
        $offset += $limit;
        $has_more = !empty($response['hasMore']);
    } while ($has_more);

    return $payments;
}

function carnets_find_or_create_customer($contact)
{
    $existing_carnet = ORM::for_table('sys_carnets')
        ->where('userid', $contact['id'])
        ->where_not_equal('asaas_customer_id', '')
        ->order_by_desc('id')
        ->find_one();
    if ($existing_carnet) return $existing_carnet['asaas_customer_id'];

    $external_reference = 'trevo-contact-' . $contact['id'];
    $found = asaas_request('GET', '/customers?externalReference=' . urlencode($external_reference));
    if (!empty($found['data'][0]['id'])) return $found['data'][0]['id'];

    $payload = array(
        'name' => $contact['account'],
        'cpfCnpj' => carnets_digits($contact['document']),
        'email' => $contact['email'],
        'mobilePhone' => carnets_digits($contact['phone']),
        'postalCode' => carnets_digits($contact['zip']),
        'address' => $contact['address'],
        'addressNumber' => 'S/N',
        'externalReference' => $external_reference,
        'notificationDisabled' => true
    );
    $payload = array_filter($payload, function ($value) { return $value !== ''; });
    $created = asaas_request('POST', '/customers', $payload);
    if (empty($created['id'])) throw new Exception('O Asaas não retornou o identificador do cliente.');
    return $created['id'];
}

function carnets_save_installments($carnet, $payments)
{
    foreach ($payments as $payment) {
        if (empty($payment['id'])) continue;
        $item = ORM::for_table('sys_carnet_installments')->where('asaas_payment_id', $payment['id'])->find_one();
        if (!$item) $item = ORM::for_table('sys_carnet_installments')->create();

        $line = array();
        try {
            $line = asaas_request('GET', '/payments/' . rawurlencode($payment['id']) . '/identificationField');
        } catch (Exception $e) {
            $line = array();
        }

        $item->carnet_id = $carnet['id'];
        $item->asaas_payment_id = $payment['id'];
        $item->installment_number = isset($payment['installmentNumber']) ? (int) $payment['installmentNumber'] : 0;
        $item->due_date = isset($payment['dueDate']) ? $payment['dueDate'] : null;
        $item->value = isset($payment['value']) ? (float) $payment['value'] : 0;
        $item->status = isset($payment['status']) ? $payment['status'] : 'PENDING';
        $item->identification_field = isset($line['identificationField']) ? $line['identificationField'] : '';
        $item->barcode = isset($line['barCode']) ? $line['barCode'] : '';
        $item->bank_slip_url = isset($payment['bankSlipUrl']) ? $payment['bankSlipUrl'] : '';
        $item->invoice_url = isset($payment['invoiceUrl']) ? $payment['invoiceUrl'] : '';
        if (isset($payment['paymentDate']) && $payment['paymentDate']) $item->paid_at = $payment['paymentDate'];
        $item->updated_at = date('Y-m-d H:i:s');
        $item->save();
    }
}

function carnets_recalculate_status($carnet_id)
{
    $total = ORM::for_table('sys_carnet_installments')->where('carnet_id', $carnet_id)->count();
    $paid = ORM::for_table('sys_carnet_installments')
        ->where('carnet_id', $carnet_id)
        ->where_in('status', array('RECEIVED', 'CONFIRMED', 'RECEIVED_IN_CASH'))
        ->count();
    $deleted = ORM::for_table('sys_carnet_installments')
        ->where('carnet_id', $carnet_id)
        ->where('status', 'DELETED')
        ->count();
    $overdue = ORM::for_table('sys_carnet_installments')->where('carnet_id', $carnet_id)->where('status', 'OVERDUE')->count();

    $carnet = ORM::for_table('sys_carnets')->find_one($carnet_id);
    if (!$carnet) return;
    if ($total > 0 && $deleted === $total) $carnet->status = 'CANCELLED';
    elseif ($total > 0 && $paid === $total) $carnet->status = 'PAID';
    elseif ($total > 0 && ($paid + $deleted) === $total && $paid > 0) $carnet->status = 'PARTIALLY_CANCELLED';
    elseif ($overdue > 0) $carnet->status = 'OVERDUE';
    elseif ($paid > 0) $carnet->status = 'PARTIALLY_PAID';
    else $carnet->status = 'PENDING';
    $carnet->updated_at = date('Y-m-d H:i:s');
    $carnet->save();
}

function carnets_whatsapp_number($number)
{
    $number = carnets_digits($number);
    if ($number !== '' && substr($number, 0, 2) !== '55') $number = '55' . $number;
    return $number;
}

function carnets_notify_settlement($invoice, $transaction, $contact, $amount)
{
    try {
        $whats = new WhatsApp();
        $client_number = $contact ? carnets_whatsapp_number($contact['phone']) : '';
        $amount_br = number_format($amount, 2, ',', '.');

        if ($client_number !== '') {
            $whats->Send(
                "Pagamento confirmado\n\nOlá " . $contact['account'] . ", recebemos R$ " . $amount_br .
                " referente à sua fatura #" . $invoice['id'] . ".\n\n" .
                APP_URL . "/?ng=client/iview/" . $invoice['id'] . "/token_" . $invoice['vtoken'],
                $client_number,
                ''
            );
        }

        $admins = ORM::for_table('sys_users')->find_many();
        foreach ($admins as $admin) {
            $admin_number = carnets_whatsapp_number($admin['phonenumber']);
            if ($admin_number === '') continue;
            $whats->Send(
                "Pagamento Asaas confirmado\n\nOlá " . $admin['fullname'] . ", foi recebido R$ " . $amount_br .
                " de " . $invoice['account'] . " e a fatura #" . $invoice['id'] . " foi atualizada.\n\n" .
                APP_URL . "/?ng=transactions/manage/" . $transaction['id'],
                $admin_number,
                ''
            );
        }
    } catch (Exception $e) {
        error_log('Falha ao notificar recebimento Asaas: ' . $e->getMessage());
    }
}

function carnets_settle_installment($item_id, $payment = array())
{
    $paid_statuses = array('RECEIVED', 'CONFIRMED', 'RECEIVED_IN_CASH');
    $db = ORM::get_db();
    $invoice = null;
    $transaction = null;
    $contact = null;
    $amount = 0;

    try {
        $db->beginTransaction();

        $item = ORM::for_table('sys_carnet_installments')
            ->raw_query('SELECT * FROM `sys_carnet_installments` WHERE `id` = ? FOR UPDATE', array($item_id))
            ->find_one();
        if (!$item || !in_array($item['status'], $paid_statuses, true)) {
            $db->rollBack();
            return false;
        }
        if (!empty($item['credited_at']) || (int) $item['transaction_id'] > 0) {
            $db->commit();
            return true;
        }

        $carnet = ORM::for_table('sys_carnets')->find_one($item['carnet_id']);
        if (!$carnet) throw new Exception('Carnê da parcela não encontrado.');

        $invoice = ORM::for_table('sys_invoices')
            ->where('userid', $carnet['userid'])
            ->where_in('status', array('Unpaid', 'Partially Paid'))
            ->order_by_asc('duedate')
            ->order_by_asc('id')
            ->find_one();

        if (!$invoice) {
            $item->settlement_error = 'Nenhuma fatura aberta encontrada para o cliente.';
            $item->updated_at = date('Y-m-d H:i:s');
            $item->save();
            $db->commit();
            return false;
        }

        $amount = isset($payment['value']) ? (float) $payment['value'] : (float) $item['value'];
        if ($amount <= 0) throw new Exception('Valor recebido inválido.');

        $current_credit = (float) $invoice['credit'];
        $pending = max(0, (float) $invoice['total'] - $current_credit);
        $invoice->credit = round($current_credit + $amount, 2);
        if ($amount + 0.009 >= $pending) {
            $invoice->status = 'Paid';
        } else {
            $invoice->status = 'Partially Paid';
        }
        $invoice->save();

        $transaction = ORM::for_table('sys_transactions')->create();
        $transaction->account = $invoice['account'];
        $transaction->type = 'Income';
        $transaction->category = 'Boleto';
        $transaction->method = 'Boleto';
        $transaction->description = 'Recebimento via Boleto Asaas: ' . $invoice['account'];
        $transaction->amount = $amount;
        $transaction->cr = $amount;
        $transaction->dr = '0.00';
        $transaction->bal = $amount;
        $transaction->payer = $invoice['account'];
        $transaction->payerid = $carnet['userid'];
        $transaction->payee = '';
        $transaction->payeeid = 0;
        $transaction->iid = $invoice['id'];
        $transaction->ref = $item['asaas_payment_id'];
        $transaction->tags = '';
        $transaction->tax = '0.00';
        $transaction->source = 'Asaas';
        $transaction->status = 'Cleared';
        $transaction->date = !empty($payment['paymentDate'])
            ? date('Y-m-d', strtotime($payment['paymentDate']))
            : date('Y-m-d');
        $transaction->updated_at = date('Y-m-d H:i:s');
        $transaction->updated_by = 0;
        $transaction->save();

        $item->invoice_id = $invoice['id'];
        $item->transaction_id = $transaction->id();
        $item->credited_at = date('Y-m-d H:i:s');
        $item->settlement_error = '';
        $item->updated_at = date('Y-m-d H:i:s');
        $item->save();

        $contact = ORM::for_table('crm_accounts')->find_one($carnet['userid']);
        $db->commit();
    } catch (Exception $e) {
        if ($db->inTransaction()) $db->rollBack();
        error_log('Falha ao contabilizar parcela Asaas #' . $item_id . ': ' . $e->getMessage());
        throw $e;
    }

    carnets_notify_settlement($invoice, $transaction, $contact, $amount);
    return true;
}

function carnets_process_paid_installments($carnet_id)
{
    $items = ORM::for_table('sys_carnet_installments')
        ->where('carnet_id', $carnet_id)
        ->where_in('status', array('RECEIVED', 'CONFIRMED', 'RECEIVED_IN_CASH'))
        ->find_many();

    foreach ($items as $item) {
        if (empty($item['credited_at']) && (int) $item['transaction_id'] === 0) {
            carnets_settle_installment($item['id']);
        }
    }
}

carnets_schema();

if ($action === 'webhook') {
    $gateway = asaas_gateway();
    $configured_token = $gateway ? trim($gateway['c1']) : '';
    $received_token = isset($_SERVER['HTTP_ASAAS_ACCESS_TOKEN']) ? $_SERVER['HTTP_ASAAS_ACCESS_TOKEN'] : '';
    if ($configured_token === '' || !hash_equals($configured_token, $received_token)) {
        http_response_code(401);
        exit('Unauthorized');
    }

    $payload = json_decode(file_get_contents('php://input'), true);
    $payment = isset($payload['payment']) && is_array($payload['payment']) ? $payload['payment'] : array();
    if (!empty($payment['id'])) {
        $item = ORM::for_table('sys_carnet_installments')->where('asaas_payment_id', $payment['id'])->find_one();
        if ($item) {
            $item->status = isset($payment['status']) ? $payment['status'] : $item['status'];
            if (!empty($payment['paymentDate'])) $item->paid_at = $payment['paymentDate'];
            $item->updated_at = date('Y-m-d H:i:s');
            $item->save();
            carnets_recalculate_status($item['carnet_id']);

            if (in_array($item['status'], array('RECEIVED', 'CONFIRMED', 'RECEIVED_IN_CASH'), true)) {
                try {
                    if (!carnets_settle_installment($item['id'], $payment)) {
                        http_response_code(500);
                        exit('Settlement pending');
                    }
                } catch (Exception $e) {
                    http_response_code(500);
                    exit('Settlement failed');
                }
            }
        }
    }
    http_response_code(200);
    exit('OK');
}

$ui->assign('_application_menu', 'invoices');
$ui->assign('_st', 'Carnês');
$ui->assign('_title', 'Carnês - ' . $config['CompanyName']);
$user = User::_info();
$ui->assign('user', $user);
$asaas_gateway = asaas_gateway();
$ui->assign('asaas_environment', $asaas_gateway ? strtolower($asaas_gateway['mode']) : 'sandbox');
$ui->assign('asaas_configured', asaas_is_configured());
$ui->assign('asaas_configuration_message', asaas_configuration_message());
$ui->assign('carnet_status_labels', array(
    'CREATING' => 'Gerando',
    'PENDING' => 'Pendente',
    'OVERDUE' => 'Vencido',
    'PARTIALLY_PAID' => 'Parcialmente pago',
    'PAID' => 'Pago',
    'RECEIVED' => 'Pago',
    'CONFIRMED' => 'Pago confirmado',
    'RECEIVED_IN_CASH' => 'Pago em dinheiro',
    'CANCELLED' => 'Cancelado',
    'PARTIALLY_CANCELLED' => 'Parcialmente cancelado',
    'DELETED' => 'Cancelado',
    'REFUNDED' => 'Estornado',
    'ERROR' => 'Erro'
));
$ui->assign('carnet_status_classes', array(
    'CREATING' => 'warning',
    'PENDING' => 'danger',
    'OVERDUE' => 'danger',
    'PARTIALLY_PAID' => 'info',
    'PAID' => 'primary',
    'RECEIVED' => 'primary',
    'CONFIRMED' => 'primary',
    'RECEIVED_IN_CASH' => 'primary',
    'CANCELLED' => 'default',
    'PARTIALLY_CANCELLED' => 'default',
    'DELETED' => 'default',
    'REFUNDED' => 'warning',
    'ERROR' => 'danger'
));

switch ($action) {
    case 'add':
        $contacts = ORM::for_table('crm_accounts')->order_by_asc('account')->find_many();
        $ui->assign('contacts', $contacts);
        $ui->assign('first_due_date', date('Y-m-d', strtotime('+30 days')));
        $ui->display('add-carnet.tpl');
        break;

    case 'create':
        $userid = (int) _post('userid');
        $description = trim(_post('description'));
        $count = (int) _post('installment_count');
        $value = carnets_amount(_post('installment_value'));
        $first_due_date = _post('first_due_date');
        $fine = carnets_amount(_post('fine', '2'));
        $interest = carnets_amount(_post('interest', '0'));
        $contact = ORM::for_table('crm_accounts')->find_one($userid);

        $errors = array();
        if (!asaas_is_configured()) $errors[] = 'Ative e configure o Asaas em Configurações > Gateways de pagamento.';
        if (!$contact) $errors[] = 'Selecione um cliente válido.';
        if ($contact && !in_array(strlen(carnets_digits($contact['document'])), array(11, 14), true)) $errors[] = 'O cliente precisa ter CPF ou CNPJ válido cadastrado.';
        if ($description === '') $errors[] = 'Informe a descrição do carnê.';
        if ($count < 2 || $count > 180) $errors[] = 'A quantidade deve ficar entre 2 e 180 parcelas.';
        if ($value < 5) $errors[] = 'O valor da parcela deve ser de pelo menos R$ 5,00.';
        $date = DateTime::createFromFormat('Y-m-d', $first_due_date);
        if (!$date || $date->format('Y-m-d') !== $first_due_date || $first_due_date < date('Y-m-d')) $errors[] = 'Informe um primeiro vencimento válido.';

        if ($errors) r2(U . 'carnets/add/', 'e', implode('<br>', $errors));

        $carnet = ORM::for_table('sys_carnets')->create();
        $carnet->userid = $userid;
        $carnet->description = $description;
        $carnet->installment_count = $count;
        $carnet->installment_value = $value;
        $carnet->total = round($count * $value, 2);
        $carnet->first_due_date = $first_due_date;
        $carnet->status = 'CREATING';
        $carnet->created_at = date('Y-m-d H:i:s');
        $carnet->updated_at = date('Y-m-d H:i:s');
        $carnet->save();

        try {
            $customer_id = carnets_find_or_create_customer($contact);
            $payload = array(
                'customer' => $customer_id,
                'billingType' => 'BOLETO',
                'installmentCount' => $count,
                'installmentValue' => $value,
                'dueDate' => $first_due_date,
                'description' => $description,
                'externalReference' => 'trevo-carnet-' . $carnet['id'],
                'postalService' => false
            );
            if ($fine > 0) $payload['fine'] = array('value' => $fine, 'type' => 'PERCENTAGE');
            if ($interest > 0) $payload['interest'] = array('value' => $interest);

            $created = asaas_request('POST', '/payments', $payload, false, 'trevo-carnet-' . $carnet['id']);
            if (empty($created['installment'])) throw new Exception('O Asaas não retornou o identificador do parcelamento.');

            $carnet->asaas_customer_id = $customer_id;
            $carnet->asaas_installment_id = $created['installment'];
            $carnet->status = 'PENDING';
            $carnet->error_message = '';
            $carnet->updated_at = date('Y-m-d H:i:s');
            $carnet->save();

            carnets_save_installments($carnet, carnets_installment_payments($created['installment']));
            carnets_recalculate_status($carnet['id']);
            r2(U . 'carnets/view/' . $carnet['id'] . '/', 's', 'Carnê criado com sucesso.');
        } catch (Exception $e) {
            $carnet->status = 'ERROR';
            $carnet->error_message = $e->getMessage();
            $carnet->updated_at = date('Y-m-d H:i:s');
            $carnet->save();
            r2(U . 'carnets/view/' . $carnet['id'] . '/', 'e', $e->getMessage());
        }
        break;

    case 'sync':
        $id = isset($routes[2]) ? (int) $routes[2] : 0;
        $carnet = ORM::for_table('sys_carnets')->find_one($id);
        if (!$carnet || $carnet['asaas_installment_id'] === '') r2(U . 'carnets/list/', 'e', 'Carnê não encontrado.');
        try {
            carnets_save_installments($carnet, carnets_installment_payments($carnet['asaas_installment_id']));
            carnets_recalculate_status($id);
            carnets_process_paid_installments($id);
            r2(U . 'carnets/view/' . $id . '/', 's', 'Situações e pagamentos atualizados pelo Asaas.');
        } catch (Exception $e) {
            r2(U . 'carnets/view/' . $id . '/', 'e', $e->getMessage());
        }
        break;

    case 'cancel':
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            r2(U . 'carnets/list/', 'e', 'Operação inválida.');
        }

        $id = isset($routes[2]) ? (int) $routes[2] : 0;
        $carnet = ORM::for_table('sys_carnets')->find_one($id);
        if (!$carnet || $carnet['asaas_installment_id'] === '') {
            r2(U . 'carnets/list/', 'e', 'Carnê não encontrado.');
        }
        if (in_array($carnet['status'], array('CANCELLED', 'PAID'), true)) {
            r2(U . 'carnets/view/' . $id . '/', 'e', 'Este carnê não pode mais ser cancelado.');
        }

        try {
            asaas_request(
                'DELETE',
                '/installments/' . rawurlencode($carnet['asaas_installment_id']) . '/payments'
            );

            $paid_statuses = array('RECEIVED', 'CONFIRMED', 'RECEIVED_IN_CASH');
            $paid = 0;
            $items = ORM::for_table('sys_carnet_installments')->where('carnet_id', $id)->find_many();
            foreach ($items as $item) {
                if (in_array($item['status'], $paid_statuses, true)) {
                    $paid++;
                    continue;
                }
                if (in_array($item['status'], array('PENDING', 'OVERDUE'), true)) {
                    $item->status = 'DELETED';
                    $item->updated_at = date('Y-m-d H:i:s');
                    $item->save();
                }
            }

            $carnet->status = $paid > 0 ? 'PARTIALLY_CANCELLED' : 'CANCELLED';
            $carnet->updated_at = date('Y-m-d H:i:s');
            $carnet->save();
            r2(U . 'carnets/view/' . $id . '/', 's', 'Parcelas pendentes e vencidas canceladas no Asaas.');
        } catch (Exception $e) {
            r2(U . 'carnets/view/' . $id . '/', 'e', $e->getMessage());
        }
        break;

    case 'payment-book':
        $id = isset($routes[2]) ? (int) $routes[2] : 0;
        $carnet = ORM::for_table('sys_carnets')->find_one($id);
        if (!$carnet || $carnet['asaas_installment_id'] === '') exit('Carnê não encontrado.');
        try {
            $pdf = asaas_request('GET', '/installments/' . rawurlencode($carnet['asaas_installment_id']) . '/paymentBook', null, true);
            header('Content-Type: application/pdf');
            header('Content-Disposition: inline; filename="carne-' . $id . '.pdf"');
            echo $pdf['body'];
        } catch (Exception $e) {
            http_response_code(502);
            echo htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8');
        }
        exit;

    case 'view':
        $id = isset($routes[2]) ? (int) $routes[2] : 0;
        $carnet = ORM::for_table('sys_carnets')->find_one($id);
        if (!$carnet) r2(U . 'carnets/list/', 'e', 'Carnê não encontrado.');
        $contact = ORM::for_table('crm_accounts')->find_one($carnet['userid']);
        $installments = ORM::for_table('sys_carnet_installments')->where('carnet_id', $id)->order_by_asc('installment_number')->find_many();
        $ui->assign('carnet', $carnet);
        $ui->assign('contact', $contact);
        $ui->assign('installments', $installments);
        $ui->display('view-carnet.tpl');
        break;

    case 'list':
    default:
        $carnets = ORM::for_table('sys_carnets')
            ->select('sys_carnets.*')
            ->select('crm_accounts.account', 'customer_name')
            ->left_outer_join('crm_accounts', array('sys_carnets.userid', '=', 'crm_accounts.id'))
            ->order_by_desc('sys_carnets.id')
            ->find_many();
        $ui->assign('carnets', $carnets);
        $ui->display('list-carnets.tpl');
        break;
}
