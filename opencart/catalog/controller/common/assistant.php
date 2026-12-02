<?php
namespace Opencart\Catalog\Controller\Common;
/**
 * Asistente de Mega Cel. La clave de Gemini se lee en el servidor.
 */
class Assistant extends \Opencart\System\Engine\Controller {
	/**
	 * @return void
	 */
	public function chat(): void {
		$this->response->addHeader('Content-Type: application/json');

		$json = [];

		if (($this->request->server['REQUEST_METHOD'] ?? '') !== 'POST') {
			$json['error'] = 'La consulta no es válida.';
		}

		if (!$json && !$this->sameHost()) {
			$json['error'] = 'La consulta no es válida.';
		}

		$message = trim((string)($this->request->post['message'] ?? ''));

		if (!$json && $message === '') {
			$json['error'] = 'Escribe tu pregunta.';
		}

		if (!$json && mb_strlen($message) > 400) {
			$json['error'] = 'La pregunta es demasiado larga. Resúmela en una frase.';
		}

		if (!$json && !$this->allowRequest()) {
			$json['error'] = 'Has consultado varias veces. Escríbenos por WhatsApp al 963 100 669.';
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
				$json['error'] = 'Ahora no pude consultar el catálogo. Inténtalo de nuevo o escríbenos al 963 100 669.';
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
		$bucket = $this->session->data['megacel_assistant'] ?? ['start' => $now, 'count' => 0];

		if ($now - (int)$bucket['start'] > 3600) {
			$bucket = ['start' => $now, 'count' => 0];
		}

		$bucket['count'] = (int)$bucket['count'] + 1;
		$this->session->data['megacel_assistant'] = $bucket;

		return $bucket['count'] <= 30;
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

		foreach (array_slice($decoded, -8) as $turn) {
			if (!is_array($turn)) {
				continue;
			}

			$role = ($turn['role'] ?? '') === 'model' ? 'model' : '';

			if (($turn['role'] ?? '') === 'user') {
				$role = 'user';
			}

			$text = trim((string)($turn['text'] ?? ''));

			if ($role === '' || $text === '') {
				continue;
			}

			$history[] = [
				'role' => $role,
				'text' => mb_substr($text, 0, 1000)
			];
		}

		return $history;
	}

	/**
	 * @param string $key
	 * @param string $message
	 * @param array<int, array{role: string, text: string}> $history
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
			'contents' => $contents,
			'generationConfig' => [
				'temperature'     => 0.2,
				'maxOutputTokens' => 220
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
			$this->log->write('Mega Cel asistente: cURL no está disponible.');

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
			CURLOPT_TIMEOUT        => 8
		]);

		$raw = curl_exec($curl);
		$code = (int)curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
		$error = curl_error($curl);

		curl_close($curl);

		if ($raw === false || $code === 0) {
			$this->log->write('Mega Cel asistente: sin respuesta de ' . $model . ($error ? ' (' . $error . ')' : ''));

			return ['text' => '', 'retry' => true];
		}

		$data = json_decode($raw, true);

		if ($code >= 400 || !is_array($data)) {
			$status = is_array($data) ? (string)($data['error']['status'] ?? '') : '';
			$this->log->write('Mega Cel asistente: ' . $model . ' HTTP ' . $code . ' ' . $status);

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

		return "Eres Celeste, la asistente de Mega Cel, tienda de tecnología móvil en Puerto Maldonado, Perú. Si te preguntan tu nombre, di que eres Celeste. Respondes en español, en frases cortas, sin markdown ni asteriscos.\n"
			. "El catálogo de abajo se leyó de la base de datos en esta consulta (" . $now->format('d/m/Y H:i') . " hora de Perú). Es la única lista vigente.\n"
			. "No inventes productos, marcas, precios ni stock. Si algo no está en el catálogo, dilo y ofrece lo que sí hay.\n"
			. "Cuando recomiendes un producto, incluye su precio y su enlace tal como aparecen.\n"
			. "Envío: si la ciudad es Puerto Maldonado o PEM, las opciones son Envío gratis o Retiro en tienda, en -12.588448, -69.195596. A otros departamentos del Perú el envío es por Shalom. Fuera del Perú no se envía.\n"
			. "Pago en Puerto Maldonado o PEM: Efectivo o Yape por el total. Por Shalom el único pago es Yape contra entrega: se adelanta el 50% del total de los productos y el resto se paga al recibir. El comprobante de Yape se envía por WhatsApp al 963100669.\n"
			. "En el pago el correo es opcional y el celular es necesario. El pedido queda pendiente hasta que la tienda lo apruebe o lo rechace.\n"
			. "No pidas contraseñas, números de tarjeta ni captures de pantalla. Si la persona quiere comprar, indícale el enlace del producto.\n"
			. "Si la pregunta no es de la tienda, vuelve al catálogo.\n\n"
			. "CATÁLOGO ACTUAL:\n" . $this->catalog();
	}

	/**
	 * @return string
	 */
	private function catalog(): string {
		$language_id = (int)$this->config->get('config_language_id');
		$store_id = (int)$this->config->get('config_store_id');
		$customer_group_id = (int)$this->config->get('config_customer_group_id');

		$query = $this->db->query("SELECT `p`.`product_id`, `pd`.`name`, `pd`.`description`, `p`.`model`, `p`.`quantity`, `p`.`price`, `p`.`tax_class_id`, `m`.`name` AS `manufacturer`, (SELECT CASE WHEN `ps`.`type` = 'P' THEN (`p`.`price` - (`p`.`price` * (`ps`.`price` / 100))) WHEN `ps`.`type` = 'S' THEN (`p`.`price` - `ps`.`price`) ELSE `ps`.`price` END FROM `" . DB_PREFIX . "product_discount` `ps` WHERE `ps`.`product_id` = `p`.`product_id` AND `ps`.`customer_group_id` = '" . $customer_group_id . "' AND `ps`.`quantity` = '1' AND `ps`.`special` = '1' AND ((`ps`.`date_start` = '0000-00-00' OR `ps`.`date_start` < NOW()) AND (`ps`.`date_end` = '0000-00-00' OR `ps`.`date_end` > NOW())) ORDER BY `ps`.`priority` ASC, `ps`.`price` ASC LIMIT 1) AS `special`, (SELECT GROUP_CONCAT(`cd`.`name` ORDER BY `cd`.`name` SEPARATOR ', ') FROM `" . DB_PREFIX . "product_to_category` `p2c` INNER JOIN `" . DB_PREFIX . "category_description` `cd` ON (`cd`.`category_id` = `p2c`.`category_id` AND `cd`.`language_id` = '" . $language_id . "') INNER JOIN `" . DB_PREFIX . "category` `c` ON (`c`.`category_id` = `p2c`.`category_id` AND `c`.`status` = '1') WHERE `p2c`.`product_id` = `p`.`product_id`) AS `categories` FROM `" . DB_PREFIX . "product` `p` INNER JOIN `" . DB_PREFIX . "product_to_store` `p2s` ON (`p2s`.`product_id` = `p`.`product_id` AND `p2s`.`store_id` = '" . $store_id . "') INNER JOIN `" . DB_PREFIX . "product_description` `pd` ON (`pd`.`product_id` = `p`.`product_id` AND `pd`.`language_id` = '" . $language_id . "') LEFT JOIN `" . DB_PREFIX . "manufacturer` `m` ON (`m`.`manufacturer_id` = `p`.`manufacturer_id`) WHERE `p`.`status` = '1' AND `p`.`date_available` <= NOW() ORDER BY `pd`.`name` ASC LIMIT 80");

		if (!$query->num_rows) {
			return "No hay productos publicados en este momento.";
		}

		$currency = $this->session->data['currency'] ?? $this->config->get('config_currency');
		$lines = [];

		foreach ($query->rows as $row) {
			$amount = ($row['special'] !== null && $row['special'] !== '') ? (float)$row['special'] : (float)$row['price'];
			$price = $this->currency->format($this->tax->calculate($amount, (int)$row['tax_class_id'], (bool)$this->config->get('config_tax')), $currency);
			$stock = (int)$row['quantity'] > 0 ? 'disponible, ' . (int)$row['quantity'] . ' unidades' : 'agotado';
			$detail = trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags((string)$row['description']), ENT_QUOTES, 'UTF-8')));
			$detail = mb_substr($detail, 0, 220);
			$href = html_entity_decode($this->url->link('product/product', 'language=' . $this->config->get('config_language') . '&product_id=' . (int)$row['product_id']), ENT_QUOTES, 'UTF-8');

			$lines[] = '- ' . $row['name']
				. ' | Marca: ' . ($row['manufacturer'] ?: 'sin marca')
				. ' | Categoría: ' . ($row['categories'] ?: 'sin categoría')
				. ' | Precio: ' . $price
				. ' | Stock: ' . $stock
				. ' | Modelo: ' . $row['model']
				. ($detail !== '' ? ' | Detalle: ' . $detail : '')
				. ' | Enlace: ' . $href;
		}

		return implode("\n", $lines);
	}
}
