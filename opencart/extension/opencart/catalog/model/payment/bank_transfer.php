<?php
namespace Opencart\Catalog\Model\Extension\Opencart\Payment;
/**
 * Class Bank Transfer
 *
 * Can be called from $this->load->model('extension/opencart/payment/bank_transfer');
 *
 * @package Opencart\Catalog\Model\Extension\Opencart\Payment
 */
class BankTransfer extends \Opencart\System\Engine\Model {
	/**
	 * Get Methods
	 *
	 * @param array<string, mixed> $address array of data
	 *
	 * @return array<string, mixed>
	 */
	public function getMethods(array $address = []): array {
		$this->load->language('extension/opencart/payment/bank_transfer');

		$shipping_code = $this->session->data['shipping_method']['code'] ?? '';
		$allowed = ['flat.gratis', 'flat.shalom', 'pickup.pickup'];

		if ($this->cart->hasSubscription() || !in_array($shipping_code, $allowed, true)) {
			$status = false;
		} else {
			$status = true;
		}

		$method_data = [];

		if ($status) {
			if ($shipping_code === 'flat.shalom') {
				$advance = $this->currency->format($this->cart->getSubTotal() / 2, $this->session->data['currency']);
				$name = 'Yape - Contra entrega (adelanto ' . $advance . ')';
			} else {
				$name = 'Yape';
			}

			$option_data['bank_transfer'] = [
				'code' => 'bank_transfer.bank_transfer',
				'name' => $name
			];

			$method_data = [
				'code'       => 'bank_transfer',
				'name'       => $name,
				'option'     => $option_data,
				'sort_order' => $this->config->get('payment_bank_transfer_sort_order')
			];
		}

		return $method_data;
	}
}
