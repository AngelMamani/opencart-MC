<?php
namespace Opencart\Admin\Controller\Common;
/**
 * Class Dashboard
 *
 * Can be loaded using $this->load->controller('common/dashboard');
 *
 * @package Opencart\Admin\Controller\Common
 */
class Dashboard extends \Opencart\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @return void
	 */
	public function index(): void {
		$this->load->language('common/dashboard');

		$this->document->setTitle($this->language->get('heading_title'));

		$data['breadcrumbs'] = [];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('text_home'),
			'href' => $this->url->link('common/dashboard', 'user_token=' . $this->session->data['user_token'])
		];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('heading_title'),
			'href' => $this->url->link('common/dashboard', 'user_token=' . $this->session->data['user_token'])
		];

		$data['store_line'] = $this->language->get('text_store');
		$data['orders_url'] = $this->url->link('sale/order', 'user_token=' . $this->session->data['user_token']);
		$data['pending_url'] = $this->url->link('sale/order', 'user_token=' . $this->session->data['user_token'] . '&filter_order_status_id=1');
		$data['products_url'] = $this->url->link('catalog/product', 'user_token=' . $this->session->data['user_token']);

		$board = $this->board();

		$data['sales_total'] = $board['sales_total'];
		$data['pending_total'] = $board['pending_total'];
		$data['pending_amount'] = $board['pending_amount'];
		$data['orders_total'] = $board['orders_total'];
		$data['low_stock'] = $board['low_stock'];
		$data['sales_days'] = $board['sales_days'];
		$data['sales_empty'] = $board['sales_empty'];
		$data['statuses'] = $board['statuses'];
		$data['payments'] = $board['payments'];
		$data['orders'] = $board['orders'];
		$data['products'] = $board['products'];

		if ($this->user->hasPermission('access', 'common/developer')) {
			$data['developer_status'] = true;
		} else {
			$data['developer_status'] = false;
		}

		$data['security'] = $this->load->controller('common/security');

		$data['user_token'] = $this->session->data['user_token'];

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('common/dashboard', $data));
	}

	/**
	 * Live figures for the Mega Cel dashboard.
	 *
	 * @return array<string, mixed>
	 */
	private function board(): array {
		$language_id = (int)$this->config->get('config_language_id');
		$customer_group_id = (int)$this->config->get('config_customer_group_id');
		$currency = (string)$this->config->get('config_currency');
		$month_start = date('Y-m-01');

		$month = $this->db->query("SELECT COUNT(*) AS `total`, COALESCE(SUM(`total`), 0) AS `amount` FROM `" . DB_PREFIX . "order` WHERE `order_status_id` > '0' AND DATE(`date_added`) >= '" . $this->db->escape($month_start) . "'")->row;
		$pending = $this->db->query("SELECT COUNT(*) AS `total`, COALESCE(SUM(`total`), 0) AS `amount` FROM `" . DB_PREFIX . "order` WHERE `order_status_id` = '1'")->row;

		$low = $this->db->query("SELECT COUNT(*) AS `total` FROM `" . DB_PREFIX . "product` WHERE `status` = '1' AND `quantity` <= '8'")->row;

		$days = [];

		for ($i = 13; $i >= 0; $i--) {
			$date = date('Y-m-d', strtotime('-' . $i . ' days'));
			$days[$date] = 0.0;
		}

		$day_query = $this->db->query("SELECT DATE(`date_added`) AS `day`, SUM(`total`) AS `amount` FROM `" . DB_PREFIX . "order` WHERE `order_status_id` > '0' AND DATE(`date_added`) >= '" . $this->db->escape(array_key_first($days)) . "' GROUP BY DATE(`date_added`)");

		foreach ($day_query->rows as $row) {
			$day = substr((string)$row['day'], 0, 10);

			if (isset($days[$day])) {
				$days[$day] = (float)$row['amount'];
			}
		}

		$peak = max($days);
		$weekdays = ['dom', 'lun', 'mar', 'mié', 'jue', 'vie', 'sáb'];
		$sales_days = [];

		foreach ($days as $date => $amount) {
			$sales_days[] = [
				'label'  => date('d/m', strtotime($date)),
				'weekday'=> $weekdays[(int)date('w', strtotime($date))],
				'amount' => $this->currency->format($amount, $currency),
				'height' => $peak > 0 ? max(4, (int)round(($amount / $peak) * 100)) : 0
			];
		}

		$priority = [
			1  => 'pending',
			17 => 'approved',
			8  => 'rejected',
			2  => 'process',
			5  => 'complete'
		];

		$status_rows = $this->db->query("SELECT `order_status_id`, `name` FROM `" . DB_PREFIX . "order_status` WHERE `language_id` = '" . $language_id . "' AND `order_status_id` IN (1, 17, 8, 2, 5)")->rows;
		$names = [];

		foreach ($status_rows as $row) {
			$names[(int)$row['order_status_id']] = $row['name'];
		}

		$counts = $this->db->query("SELECT `order_status_id`, COUNT(*) AS `total` FROM `" . DB_PREFIX . "order` WHERE `order_status_id` > '0' GROUP BY `order_status_id`")->rows;
		$by_status = [];
		$other = 0;

		foreach ($counts as $row) {
			$status_id = (int)$row['order_status_id'];

			if (isset($priority[$status_id])) {
				$by_status[$status_id] = (int)$row['total'];
			} else {
				$other += (int)$row['total'];
			}
		}

		$status_peak = max(1, $other, $by_status ? max($by_status) : 0);
		$statuses = [];

		foreach ($priority as $status_id => $tone) {
			$total = $by_status[$status_id] ?? 0;
			$statuses[] = [
				'name'  => $names[$status_id] ?? (string)$status_id,
				'tone'  => $tone,
				'total' => $total,
				'width' => (int)round(($total / $status_peak) * 100)
			];
		}

		if ($other > 0) {
			$statuses[] = [
				'name'  => 'Otros',
				'tone'  => 'other',
				'total' => $other,
				'width' => (int)round(($other / $status_peak) * 100)
			];
		}

		$payment_rows = $this->db->query("SELECT `payment_method`, COUNT(*) AS `total`, SUM(`total`) AS `amount` FROM `" . DB_PREFIX . "order` WHERE `order_status_id` > '0' GROUP BY `payment_method`")->rows;
		$payment_groups = [];

		foreach ($payment_rows as $row) {
			$label = $this->paymentName((string)$row['payment_method']);

			if (!isset($payment_groups[$label])) {
				$payment_groups[$label] = ['total' => 0, 'amount' => 0.0];
			}

			$payment_groups[$label]['total'] += (int)$row['total'];
			$payment_groups[$label]['amount'] += (float)$row['amount'];
		}

		$payment_peak = 1;

		foreach ($payment_groups as $group) {
			$payment_peak = max($payment_peak, $group['total']);
		}

		$payments = [];

		foreach ($payment_groups as $label => $group) {
			$payments[] = [
				'name'   => $label,
				'total'  => $group['total'],
				'amount' => $this->currency->format($group['amount'], $currency),
				'width'  => (int)round(($group['total'] / $payment_peak) * 100)
			];
		}

		$order_rows = $this->db->query("SELECT `o`.`order_id`, `o`.`firstname`, `o`.`lastname`, `o`.`total`, `o`.`currency_code`, `o`.`currency_value`, `o`.`payment_method`, `o`.`date_added`, `os`.`name` AS `status` FROM `" . DB_PREFIX . "order` `o` LEFT JOIN `" . DB_PREFIX . "order_status` `os` ON (`o`.`order_status_id` = `os`.`order_status_id` AND `os`.`language_id` = '" . $language_id . "') WHERE `o`.`order_status_id` > '0' ORDER BY `o`.`date_added` DESC LIMIT 6")->rows;
		$orders = [];

		foreach ($order_rows as $row) {
			$orders[] = [
				'order_id' => (int)$row['order_id'],
				'customer' => trim($row['firstname'] . ' ' . $row['lastname']),
				'status'   => $row['status'] ?: '—',
				'payment'  => $this->paymentName((string)$row['payment_method']),
				'date'     => date('d/m/Y H:i', strtotime($row['date_added'])),
				'total'    => $this->currency->format((float)$row['total'], (string)$row['currency_code'], (float)$row['currency_value']),
				'view'     => $this->url->link('sale/order.info', 'user_token=' . $this->session->data['user_token'] . '&order_id=' . (int)$row['order_id'])
			];
		}

		$product_rows = $this->db->query("SELECT `p`.`product_id`, `pd`.`name`, `p`.`quantity`, `p`.`price`, (SELECT CASE WHEN `ps`.`type` = 'P' THEN (`p`.`price` - (`p`.`price` * (`ps`.`price` / 100))) WHEN `ps`.`type` = 'S' THEN (`p`.`price` - `ps`.`price`) ELSE `ps`.`price` END FROM `" . DB_PREFIX . "product_discount` `ps` WHERE `ps`.`product_id` = `p`.`product_id` AND `ps`.`customer_group_id` = '" . $customer_group_id . "' AND `ps`.`quantity` = '1' AND `ps`.`special` = '1' AND ((`ps`.`date_start` = '0000-00-00' OR `ps`.`date_start` < NOW()) AND (`ps`.`date_end` = '0000-00-00' OR `ps`.`date_end` > NOW())) ORDER BY `ps`.`priority` ASC, `ps`.`price` ASC LIMIT 1) AS `special` FROM `" . DB_PREFIX . "product` `p` LEFT JOIN `" . DB_PREFIX . "product_description` `pd` ON (`p`.`product_id` = `pd`.`product_id` AND `pd`.`language_id` = '" . $language_id . "') WHERE `p`.`status` = '1' ORDER BY `p`.`quantity` ASC, `pd`.`name` ASC")->rows;
		$stock_peak = 1;

		foreach ($product_rows as $row) {
			$stock_peak = max($stock_peak, (int)$row['quantity']);
		}

		$products = [];

		foreach ($product_rows as $row) {
			$price = $row['special'] !== null ? (float)$row['special'] : (float)$row['price'];
			$quantity = (int)$row['quantity'];

			$products[] = [
				'name'     => $row['name'],
				'quantity' => $quantity,
				'low'      => $quantity <= 8,
				'price'    => $this->currency->format($price, $currency),
				'width'    => (int)round(($quantity / $stock_peak) * 100),
				'edit'     => $this->url->link('catalog/product.form', 'user_token=' . $this->session->data['user_token'] . '&product_id=' . (int)$row['product_id'])
			];
		}

		return [
			'sales_total'    => $this->currency->format((float)$month['amount'], $currency),
			'pending_total'  => (int)$pending['total'],
			'pending_amount' => $this->currency->format((float)$pending['amount'], $currency),
			'orders_total'   => (int)$month['total'],
			'low_stock'      => (int)$low['total'],
			'sales_days'     => $sales_days,
			'sales_empty'    => $peak <= 0,
			'statuses'       => $statuses,
			'payments'       => $payments,
			'orders'         => $orders,
			'products'       => $products
		];
	}

	/**
	 * Readable payment name from the stored method.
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

		return $stored !== '' ? $stored : '—';
	}
}
