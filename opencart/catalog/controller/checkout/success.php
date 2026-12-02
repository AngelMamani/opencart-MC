<?php
namespace Opencart\Catalog\Controller\Checkout;
/**
 * Class Success
 *
 * @package Opencart\Catalog\Controller\Checkout
 */
class Success extends \Opencart\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @return void
	 */
	public function index(): void {
		$this->load->language('checkout/success');

		$data['receipt'] = [];

		if (isset($this->session->data['order_id'])) {
			$this->load->model('checkout/order');

			$order = $this->model_checkout_order->getOrder((int)$this->session->data['order_id']);

			if ($order) {
				$payment = is_array($order['payment_method']) ? $order['payment_method'] : [];
				$code = $payment['code'] ?? '';
				$yape = $code === 'bank_transfer.bank_transfer';
				$lines = [$yape ? 'Hola Mega Cel, adjunto el baucher de mi pago con Yape.' : 'Hola Mega Cel, confirmo mi pedido. Pagaré en efectivo.', 'Pedido #' . $order['order_id']];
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

				if ($yape) {
					$lines[] = 'Adjunto la captura del pago.';
				} else {
					$lines[] = 'Pago en efectivo al recibir o al recoger en tienda.';
				}

				$data['receipt'] = [
					'order_id' => $order['order_id'],
					'payment'  => $payment['name'] ?? '',
					'yape'     => $yape,
					'qr'       => 'image/catalog/megacel/yape-qr.png',
					'whatsapp' => 'https://wa.me/51963100669?text=' . rawurlencode(implode("\n", $lines)),
					'whatsapp_label' => $yape ? 'Enviar baucher por WhatsApp' : 'Enviar pedido por WhatsApp',
					'history'  => (int)$order['customer_id'] > 0 ? $this->url->link('account/order', 'language=' . $this->config->get('config_language')) : ''
				];
			}

			$this->cart->clear();

			unset($this->session->data['order_id']);
			unset($this->session->data['payment_method']);
			unset($this->session->data['payment_methods']);
			unset($this->session->data['shipping_method']);
			unset($this->session->data['shipping_methods']);
			unset($this->session->data['comment']);
			unset($this->session->data['agree']);
			unset($this->session->data['coupon']);
			unset($this->session->data['reward']);
		}

		$this->document->setTitle($this->language->get('heading_title'));

		$data['breadcrumbs'] = [];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('text_home'),
			'href' => $this->url->link('common/home', 'language=' . $this->config->get('config_language'))
		];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('text_basket'),
			'href' => $this->url->link('checkout/cart', 'language=' . $this->config->get('config_language'))
		];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('text_checkout'),
			'href' => $this->url->link('checkout/checkout', 'language=' . $this->config->get('config_language'))
		];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('text_success'),
			'href' => $this->url->link('checkout/success', 'language=' . $this->config->get('config_language'))
		];

		if ($this->customer->isLogged()) {
			$data['text_message'] = sprintf($this->language->get('text_customer'), $this->url->link('account/account', 'language=' . $this->config->get('config_language') . '&customer_token=' . $this->session->data['customer_token']), $this->url->link('account/order', 'language=' . $this->config->get('config_language') . '&customer_token=' . $this->session->data['customer_token']), $this->url->link('account/download', 'language=' . $this->config->get('config_language') . '&customer_token=' . $this->session->data['customer_token']), $this->url->link('information/contact', 'language=' . $this->config->get('config_language')));
		} else {
			$data['text_message'] = sprintf($this->language->get('text_guest'), $this->url->link('information/contact', 'language=' . $this->config->get('config_language')));
		}

		$data['continue'] = $this->url->link('common/home', 'language=' . $this->config->get('config_language'));

		$data['column_left'] = $this->load->controller('common/column_left');
		$data['column_right'] = $this->load->controller('common/column_right');
		$data['content_top'] = $this->load->controller('common/content_top');
		$data['content_bottom'] = $this->load->controller('common/content_bottom');
		$data['footer'] = $this->load->controller('common/footer');
		$data['header'] = $this->load->controller('common/header');

		$this->response->setOutput($this->load->view('common/success', $data));
	}
}
