<?php
namespace Opencart\Admin\Controller\Common;
/**
 * Asistente del panel. La clave de Gemini se lee en el servidor.
 */
class Assistant extends \Opencart\System\Engine\Controller {
	/**
	 * @return void
	 */
	public function chat(): void {
		$this->response->addHeader('Content-Type: application/json');

		$json = [];

		if (!$this->user->isLogged() || !isset($this->request->get['user_token'], $this->session->data['user_token']) || $this->request->get['user_token'] !== $this->session->data['user_token']) {
			$json['error'] = 'Tu sesión del panel expiró. Entra de nuevo.';
		}

		if (!$json && ($this->request->server['REQUEST_METHOD'] ?? '') !== 'POST') {
			$json['error'] = 'La consulta no es válida.';
		}

		if (!$json && !$this->sameHost()) {
			$json['error'] = 'La consulta no es válida.';
		}

		$message = trim((string)($this->request->post['message'] ?? ''));

		if (!$json && $message === '') {
			$json['error'] = 'Escribe tu pregunta.';
		}

		if (!$json && mb_strlen($message) > 800) {
			$json['error'] = 'La pregunta es demasiado larga. Resúmela un poco.';
		}

		if (!$json && !$this->allowRequest()) {
			$json['error'] = 'Has consultado varias veces. Espera un momento y vuelve a intentar.';
		}

		if (!$json) {
			$key_file = DIR_SYSTEM . 'config/megacel_gemini.php';

			if (!is_file($key_file)) {
				$json['error'] = 'El asistente no está configurado.';
			} else {
				require_once $key_file;
			}
		}

		if (!$json && (!defined('MEGACEL_GEMINI_KEY') || MEGACEL_GEMINI_KEY === '')) {
			$json['error'] = 'El asistente no está configurado.';
		}

		if (!$json) {
			$reply = $this->ask(MEGACEL_GEMINI_KEY, $message, $this->history());

			if ($reply === '') {
				$json['error'] = 'Ahora no pude consultar la tienda. Inténtalo de nuevo.';
			} else {
				$json['reply'] = $reply;
			}
		}

		$this->response->setOutput(json_encode($json));
	}

	/**
	 * @return bool
	 */
	private function sameHost(): bool {
		$referer = (string)($this->request->server['HTTP_REFERER'] ?? '');
		$host = (string)($this->request->server['HTTP_HOST'] ?? '');

		if ($referer === '' || $host === '') {
			return $referer === '';
		}

		$referer_host = parse_url($referer, PHP_URL_HOST);
		$this_host = parse_url('http://' . $host, PHP_URL_HOST);

		return is_string($referer_host) && is_string($this_host) && strcasecmp($referer_host, $this_host) === 0;
	}

	/**
	 * @return bool
	 */
	private function allowRequest(): bool {
		$now = time();
		$bucket = $this->session->data['megacel_admin_assistant'] ?? ['start' => $now, 'count' => 0];

		if ($now - (int)$bucket['start'] > 3600) {
			$bucket = ['start' => $now, 'count' => 0];
		}

		$bucket['count'] = (int)$bucket['count'] + 1;
		$this->session->data['megacel_admin_assistant'] = $bucket;

		return $bucket['count'] <= 40;
	}

	/**
	 * @return array<int, array{role: string, text: string}>
	 */
	private function history(): array {
		$decoded = json_decode(html_entity_decode((string)($this->request->post['history'] ?? '[]'), ENT_QUOTES, 'UTF-8'), true);
		$history = [];

		if (!is_array($decoded)) {
			return $history;
		}

		foreach (array_slice($decoded, -6) as $turn) {
			if (!is_array($turn)) {
				continue;
			}

			$role = '';

			if (($turn['role'] ?? '') === 'user') {
				$role = 'user';
			} elseif (($turn['role'] ?? '') === 'model') {
				$role = 'model';
			}

			$text = trim((string)($turn['text'] ?? ''));

			if ($role === '' || $text === '') {
				continue;
			}

			$history[] = [
				'role' => $role,
				'text' => mb_substr($text, 0, 1200)
			];
		}

		return $history;
	}

	/**
	 * @param string                                               $key
	 * @param string                                               $message
	 * @param array<int, array{role: string, text: string}>        $history
	 *
	 * @return string
	 */
	private function ask(string $key, string $message, array $history): string {
		$contents = [];

		foreach ($history as $turn) {
			$contents[] = [
				'role'  => $turn['role'],
				'parts' => [['text' => $turn['text']]]
			];
		}

		$contents[] = [
			'role'  => 'user',
			'parts' => [['text' => $message]]
		];

		$body = [
			'system_instruction' => [
				'parts' => [['text' => $this->instruction()]]
			],
			'contents'           => $contents,
			'generationConfig'   => [
				'temperature'     => 0.2,
				'maxOutputTokens' => 360
			]
		];

		$payload = json_encode($body);
		$models = array_values(array_unique([
			defined('MEGACEL_GEMINI_MODEL') ? MEGACEL_GEMINI_MODEL : 'gemini-3.5-flash-lite',
			'gemini-flash-lite-latest',
			'gemini-3-flash-preview'
		]));

		foreach ($models as $model) {
			$result = $this->generate($key, $model, $payload);

			if ($result['text'] !== '') {
				return $result['text'];
			}

			if (!$result['retry']) {
				break;
			}
		}

		return '';
	}

	/**
	 * @param string $key
	 * @param string $model
	 * @param string $payload
	 *
	 * @return array{text: string, retry: bool}
	 */
	private function generate(string $key, string $model, string $payload): array {
		if (!function_exists('curl_init')) {
			$this->log->write('Mega Cel panel: cURL no está disponible.');

			return ['text' => '', 'retry' => false];
		}

		$curl = curl_init('https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode($model) . ':generateContent');

		curl_setopt_array($curl, [
			CURLOPT_POST           => true,
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_HTTPHEADER     => [
				'Content-Type: application/json',
				'x-goog-api-key: ' . $key
			],
			CURLOPT_POSTFIELDS     => $payload,
			CURLOPT_CONNECTTIMEOUT => 5,
			CURLOPT_TIMEOUT        => 10
		]);

		$raw = curl_exec($curl);
		$code = (int)curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
		$error = curl_error($curl);

		curl_close($curl);

		if ($raw === false || $code === 0) {
			$this->log->write('Mega Cel panel: sin respuesta de ' . $model . ($error ? ' (' . $error . ')' : ''));

			return ['text' => '', 'retry' => true];
		}

		$data = json_decode($raw, true);

		if ($code >= 400 || !is_array($data)) {
			$status = is_array($data) ? (string)($data['error']['status'] ?? '') : '';
			$this->log->write('Mega Cel panel: ' . $model . ' HTTP ' . $code . ' ' . $status);

			return ['text' => '', 'retry' => in_array($code, [408, 429, 500, 502, 503, 504], true)];
		}

		$text = '';

		foreach ($data['candidates'][0]['content']['parts'] ?? [] as $part) {
			if (!empty($part['thought'])) {
				continue;
			}

			$text .= (string)($part['text'] ?? '');
		}

		return ['text' => trim($text), 'retry' => $text === ''];
	}

	/**
	 * @return string
	 */
	private function instruction(): string {
		$now = new \DateTime('now', new \DateTimeZone('America/Lima'));

		return "Eres Celeste, la asistente del panel administrativo de Mega Cel, tienda de tecnología en Puerto Maldonado, Perú. Respondes en español, en frases cortas, sin markdown ni asteriscos.\n"
			. "Los datos de abajo se leyeron de la base en esta consulta (" . $now->format('d/m/Y H:i') . " hora de Perú). Son la única fuente. No inventes ventas, pedidos, clientes, stock ni precios.\n"
			. "Si un dato no está en la lista, di que no aparece.\n"
			. "No puedes aprobar, rechazar, cancelar ni modificar pedidos. No cambias precios, stock, pagos ni envíos. Si te lo piden, di que eso se hace en el panel, en Pedidos o en Productos, y que tú solo informas.\n"
			. "Si piden redactar un producto, responde exactamente con dos líneas: Nombre: y Descripción:. Usa solo lo que la persona contó. No digas que el producto ya se guardó.\n"
			. "El pedido nuevo queda Pendiente hasta que la persona lo marque Aprobado o Rechazado en Pedidos.\n"
			. "Pago local: Efectivo o Yape. Fuera de Puerto Maldonado, dentro del Perú, el envío es Shalom y el pago es Yape contra entrega por el 50% ahora. Fuera del Perú no hay envío.\n"
			. "Si la pregunta no es de la tienda, vuelve a las ventas, los pedidos o el catálogo.\n\n"
			. "DATOS ACTUALES:\n" . $this->snapshot();
	}

	/**
	 * @return string
	 */
	private function snapshot(): string {
		$language_id = (int)$this->config->get('config_language_id');
		$customer_group_id = (int)$this->config->get('config_customer_group_id');
		$currency = (string)$this->config->get('config_currency');
		$month_start = date('Y-m-01');

		$month = $this->db->query("SELECT COUNT(*) AS `total`, COALESCE(SUM(`total`), 0) AS `amount` FROM `" . DB_PREFIX . "order` WHERE `order_status_id` > '0' AND DATE(`date_added`) >= '" . $this->db->escape($month_start) . "'")->row;
		$pending = $this->db->query("SELECT COUNT(*) AS `total`, COALESCE(SUM(`total`), 0) AS `amount` FROM `" . DB_PREFIX . "order` WHERE `order_status_id` = '1'")->row;
		$low = $this->db->query("SELECT COUNT(*) AS `total` FROM `" . DB_PREFIX . "product` WHERE `status` = '1' AND `quantity` <= '8'")->row;

		$lines = [];
		$lines[] = 'Ventas de este mes: ' . (int)$month['total'] . ' pedidos, ' . $this->currency->format((float)$month['amount'], $currency) . '.';
		$lines[] = 'Pedidos pendientes: ' . (int)$pending['total'] . ', por ' . $this->currency->format((float)$pending['amount'], $currency) . '.';
		$lines[] = 'Productos con stock de 8 unidades o menos: ' . (int)$low['total'] . '.';

		$orders = $this->db->query("SELECT `o`.`order_id`, `o`.`firstname`, `o`.`lastname`, `o`.`total`, `o`.`currency_code`, `o`.`currency_value`, `o`.`payment_method`, `o`.`date_added`, `os`.`name` AS `status` FROM `" . DB_PREFIX . "order` `o` LEFT JOIN `" . DB_PREFIX . "order_status` `os` ON (`o`.`order_status_id` = `os`.`order_status_id` AND `os`.`language_id` = '" . $language_id . "') WHERE `o`.`order_status_id` > '0' ORDER BY `o`.`date_added` DESC LIMIT 8");

		$lines[] = 'Últimos pedidos:';

		if (!$orders->num_rows) {
			$lines[] = '- No hay pedidos registrados.';
		}

		foreach ($orders->rows as $row) {
			$lines[] = '- Pedido ' . (int)$row['order_id']
				. ' | Cliente: ' . trim($row['firstname'] . ' ' . $row['lastname'])
				. ' | Estado: ' . ($row['status'] ?: 'sin estado')
				. ' | Pago: ' . $this->paymentName((string)$row['payment_method'])
				. ' | Total: ' . $this->currency->format((float)$row['total'], (string)$row['currency_code'], (float)$row['currency_value'])
				. ' | Fecha: ' . date('d/m/Y H:i', strtotime($row['date_added']));
		}

		$products = $this->db->query("SELECT `pd`.`name`, `p`.`model`, `p`.`quantity`, `p`.`price`, `m`.`name` AS `manufacturer`, (SELECT CASE WHEN `ps`.`type` = 'P' THEN (`p`.`price` - (`p`.`price` * (`ps`.`price` / 100))) WHEN `ps`.`type` = 'S' THEN (`p`.`price` - `ps`.`price`) ELSE `ps`.`price` END FROM `" . DB_PREFIX . "product_discount` `ps` WHERE `ps`.`product_id` = `p`.`product_id` AND `ps`.`customer_group_id` = '" . $customer_group_id . "' AND `ps`.`quantity` = '1' AND `ps`.`special` = '1' AND ((`ps`.`date_start` = '0000-00-00' OR `ps`.`date_start` < NOW()) AND (`ps`.`date_end` = '0000-00-00' OR `ps`.`date_end` > NOW())) ORDER BY `ps`.`priority` ASC, `ps`.`price` ASC LIMIT 1) AS `special` FROM `" . DB_PREFIX . "product` `p` LEFT JOIN `" . DB_PREFIX . "product_description` `pd` ON (`p`.`product_id` = `pd`.`product_id` AND `pd`.`language_id` = '" . $language_id . "') LEFT JOIN `" . DB_PREFIX . "manufacturer` `m` ON (`m`.`manufacturer_id` = `p`.`manufacturer_id`) WHERE `p`.`status` = '1' ORDER BY `p`.`quantity` ASC, `pd`.`name` ASC LIMIT 40");

		$lines[] = 'Catálogo activo:';

		if (!$products->num_rows) {
			$lines[] = '- No hay productos publicados.';
		}

		foreach ($products->rows as $row) {
			$amount = ($row['special'] !== null && $row['special'] !== '') ? (float)$row['special'] : (float)$row['price'];
			$lines[] = '- ' . $row['name']
				. ' | Marca: ' . ($row['manufacturer'] ?: 'sin marca')
				. ' | Precio: ' . $this->currency->format($amount, $currency)
				. ' | Stock: ' . (int)$row['quantity']
				. ' | Modelo: ' . $row['model'];
		}

		return implode("\n", $lines);
	}

	/**
	 * @param string $stored
	 *
	 * @return string
	 */
	private function paymentName(string $stored): string {
		$decoded = json_decode($stored, true);

		if (is_array($decoded) && !empty($decoded['name'])) {
			return (string)$decoded['name'];
		}

		if (str_contains($stored, 'bank_transfer')) {
			return 'Yape';
		}

		if (str_contains($stored, 'cod')) {
			return 'Efectivo';
		}

		return $stored !== '' ? $stored : 'sin pago';
	}
}
