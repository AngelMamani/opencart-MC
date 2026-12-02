<?php
namespace Opencart\Catalog\Model\Extension\Opencart\Shipping;
/**
 * Class Flat
 *
 * Can be called from $this->load->model('extension/opencart/shipping/flat');
 *
 * @package Opencart\Catalog\Model\Extension\Opencart\Shipping
 */
class Flat extends \Opencart\System\Engine\Model {
	/**
	 * Get Quote
	 *
	 * @param array<string, mixed> $address array of data
	 *
	 * @return array<string, mixed>
	 */
	public function getQuote(array $address): array {
		$this->load->language('extension/opencart/shipping/flat');

		// Geo Zone
		$this->load->model('localisation/geo_zone');

		$results = $this->model_localisation_geo_zone->getGeoZone((int)$this->config->get('shipping_flat_geo_zone_id'), (int)$address['country_id'], (int)$address['zone_id']);

		if (!$this->config->get('shipping_flat_geo_zone_id')) {
			$status = true;
		} elseif ($results) {
			$status = true;
		} else {
			$status = false;
		}

		$method_data = [];

		if ($status) {
			$country_id = (int)($address['country_id'] ?? 0);
			$city = strtolower(trim((string)($address['city'] ?? '')));

			if ($country_id !== 167) {
				return [
					'code'       => 'flat',
					'name'       => 'Envío',
					'quote'      => [],
					'sort_order' => $this->config->get('shipping_flat_sort_order'),
					'error'      => 'Solo enviamos dentro del Perú.'
				];
			}

			$local = str_contains($city, 'maldonado') || trim($city) === 'pem' || str_replace(['.', ' '], '', $city) === 'pem';
			$quote_code = $local ? 'gratis' : 'shalom';
			$quote_name = $local ? 'Envío gratis' : 'Envío por Shalom';

			$method_data = [
				'code'       => 'flat',
				'name'       => 'Envío nacional',
				'quote'      => [
					$quote_code => [
						'code'         => 'flat.' . $quote_code,
						'name'         => $quote_name,
						'cost'         => 0.00,
						'tax_class_id' => 0,
						'text'         => $this->currency->format(0.00, $this->session->data['currency'])
					]
				],
				'sort_order' => $this->config->get('shipping_flat_sort_order'),
				'error'      => false
			];
		}

		return $method_data;
	}
}
