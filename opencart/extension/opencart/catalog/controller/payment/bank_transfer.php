<?php
namespace Opencart\Catalog\Controller\Extension\Opencart\Payment;
/**
 * Class Bank Transfer
 *
 * @package Opencart\Catalog\Controller\Extension\Opencart\Payment
 */
class BankTransfer extends \Opencart\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @return string
	 */
	public function index(): string {
		$this->load->language('extension/opencart/payment/bank_transfer');

		$data['language'] = $this->config->get('config_language');
		$data['qr'] = 'image/catalog/megacel/yape-qr.png';
		$shalom = ($this->session->data['shipping_method']['code'] ?? '') === 'flat.shalom';
		$advance = $this->currency->format($this->cart->getSubTotal() / 2, $this->session->data['currency']);
		$data['title'] = $shalom ? 'Yape - Contra entrega' : 'Yape';
		$stored = trim((string)$this->config->get('payment_bank_transfer_bank_' . (int)$this->config->get('config_language_id')));
		$instruction = $shalom
			? 'Paga ahora el 50% del total de los productos (' . $advance . ') con Yape. El resto se cobra contra entrega cuando Shalom lo lleva. Envía la captura del baucher por WhatsApp.'
			: 'Escanea el QR, paga el total y envía la captura del baucher por WhatsApp junto con los datos del pedido.';
		$data['text'] = $stored !== '' ? $stored . "\n\n" . $instruction : $instruction;
		$data['whatsapp'] = $this->whatsappUrl();

		return $this->load->view('extension/opencart/payment/bank_transfer', $data);
	}

	/**
	 * Confirm
	 *
	 * @return void
	 */
	public function confirm(): void {
		$this->load->language('extension/opencart/payment/bank_transfer');

		$json = [];

		if (!isset($this->session->data['order_id'])) {
			$json['error'] = $this->language->get('error_order');
		}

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

		if (!isset($this->session->data['payment_method']) || $this->session->data['payment_method']['code'] != 'bank_transfer.bank_transfer') {
			$json['error'] = $this->language->get('error_payment_method');
		}

		if (!$json) {
			$comment = "Pedido pendiente de aprobación.\nPago con Yape a nombre de Angel Damian Mamani Mamani.\nEl cliente debe enviar la captura del pago al WhatsApp 963100669.";

			if (($this->session->data['shipping_method']['code'] ?? '') === 'flat.shalom') {
				$advance = $this->currency->format($this->cart->getSubTotal() / 2, $this->session->data['currency']);
				$comment .= "\nAdelanto Yape - Contra entrega (50%): " . $advance . ". El saldo se cobra al entregar.";
			}

			$this->load->model('checkout/order');

			$this->model_checkout_order->addHistory($this->session->data['order_id'], (int)$this->config->get('payment_bank_transfer_order_status_id'), $comment, true);

			$json['redirect'] = $this->url->link('checkout/success', 'language=' . $this->config->get('config_language'), true);
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * @return string
	 */
	private function whatsappUrl(): string {
		$order_id = (int)($this->session->data['order_id'] ?? 0);
		$lines = ['Hola Mega Cel, adjunto el baucher de mi pago con Yape.'];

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

				$shipping_code = is_array($order['shipping_method']) ? ($order['shipping_method']['code'] ?? '') : '';

				if ($shipping_code === 'flat.shalom') {
					$product_total = 0.0;

					foreach ($order['products'] as $product) {
						$product_total += (float)$product['total'];
					}

					$lines[] = 'Adelanto Yape (50%): ' . $this->currency->format($product_total / 2, $order['currency_code'], $order['currency_value']);
					$lines[] = 'Saldo contra entrega: ' . $this->currency->format($product_total / 2, $order['currency_code'], $order['currency_value']);
				}
			}
		}

		$lines[] = 'Adjunto la captura del pago.';

		return 'https://wa.me/51963100669?text=' . rawurlencode(implode("\n", $lines));
	}
}
