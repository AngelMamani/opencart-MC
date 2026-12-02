<?php
namespace Opencart\Catalog\Controller\Extension\Opencart\Payment;
/**
 * Class Cod
 *
 * @package Opencart\Catalog\Controller\Extension\Opencart\Payment
 */
class Cod extends \Opencart\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @return string
	 */
	public function index(): string {
		$this->load->language('extension/opencart/payment/cod');

		$data['language'] = $this->config->get('config_language');
		$data['name'] = $this->session->data['payment_method']['name'] ?? 'Efectivo';
		$data['note'] = 'Pagas en efectivo al recibir el envío o al recoger en tienda. Envía los datos del pedido por WhatsApp. Queda pendiente hasta que el administrador lo apruebe.';
		$data['whatsapp'] = $this->whatsappUrl();

		return $this->load->view('extension/opencart/payment/cod', $data);
	}

	/**
	 * Confirm
	 *
	 * @return void
	 */
	public function confirm(): void {
		$this->load->language('extension/opencart/payment/cod');

		$json = [];

		// Order
		if (isset($this->session->data['order_id'])) {
			$this->load->model('checkout/order');

			$order_info = $this->model_checkout_order->getOrder($this->session->data['order_id']);

			if (!$order_info) {
				$json['redirect'] = $this->url->link('checkout/failure', 'language=' . $this->config->get('config_language'), true);

				unset($this->session->data['order_id']);
			}
		} else {
			$json['error'] = $this->language->get('error_order');
		}

		if (!isset($this->session->data['payment_method']) || $this->session->data['payment_method']['code'] != 'cod.cod') {
			$json['error'] = $this->language->get('error_payment_method');
		}

		if (!$json) {
			// Order
			$this->load->model('checkout/order');

			$this->model_checkout_order->addHistory($this->session->data['order_id'], $this->config->get('payment_cod_order_status_id'));

			$json['redirect'] = $this->url->link('checkout/success', 'language=' . $this->config->get('config_language'), true);
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * @return string
	 */
	private function whatsappUrl(): string {
		$lines = ['Hola Mega Cel, confirmo mi pedido. Pagaré en efectivo.'];
		$order_id = (int)($this->session->data['order_id'] ?? 0);

		if ($order_id) {
			$this->load->model('checkout/order');
			$order = $this->model_checkout_order->getOrder($order_id);

			if ($order) {
				$lines[] = 'Pedido #' . $order['order_id'];
				$lines[] = 'Cliente: ' . trim($order['firstname'] . ' ' . $order['lastname']);
				$lines[] = 'Celular: ' . $order['telephone'];
				$lines[] = 'Correo: ' . $order['email'];
				$shipping = is_array($order['shipping_method']) ? ($order['shipping_method']['name'] ?? '') : '';
				$lines[] = 'Envío: ' . $shipping;
				$lines[] = 'Dirección: ' . trim($order['shipping_address_1'] . ', ' . $order['shipping_city'] . ', ' . $order['shipping_zone']);
				$lines[] = 'Productos:';

				foreach ($order['products'] as $product) {
					$lines[] = '- ' . $product['quantity'] . ' x ' . $product['name'] . ' — ' . $this->currency->format((float)$product['total'], $order['currency_code'], $order['currency_value']);
				}

				$lines[] = 'Total: ' . $this->currency->format((float)$order['total'], $order['currency_code'], $order['currency_value']);
				$lines[] = 'Pago en efectivo al recibir o al recoger en tienda.';
			}
		}

		return 'https://wa.me/51963100669?text=' . rawurlencode(implode("\n", $lines));
	}
}
