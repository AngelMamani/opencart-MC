<?php
namespace Opencart\Admin\Controller\Common;
/**
 * Class Column Left
 *
 * Can be loaded using $this->load->controller('common/column_left');
 *
 * @package Opencart\Admin\Controller\Common
 */
class ColumnLeft extends \Opencart\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @return string
	 */
	public function index(): string {
		if (isset($this->request->get['user_token']) && isset($this->session->data['user_token']) && ((string)$this->request->get['user_token'] == $this->session->data['user_token'])) {
			$this->load->language('common/column_left');

			// Create a 3 level menu array
			// Level 2 cannot have children

			// Menu
			$data['menus'][] = [
				'id'       => 'menu-dashboard',
				'icon'     => 'fa-solid fa-gauge-high',
				'name'     => $this->language->get('text_dashboard'),
				'href'     => $this->url->link('common/dashboard', 'user_token=' . $this->session->data['user_token']),
				'children' => []
			];

			$token = 'user_token=' . $this->session->data['user_token'];

			if ($this->user->hasPermission('access', 'sale/order')) {
				$data['menus'][] = [
					'id'       => 'menu-sale',
					'icon'     => 'fa-solid fa-bag-shopping',
					'name'     => $this->language->get('text_order'),
					'href'     => $this->url->link('sale/order', $token),
					'children' => []
				];
			}

			$catalog = [];

			if ($this->user->hasPermission('access', 'catalog/product')) {
				$catalog[] = [
					'name'     => $this->language->get('text_product'),
					'href'     => $this->url->link('catalog/product', $token),
					'icon'     => 'fa-solid fa-mobile-screen-button',
					'children' => []
				];
			}

			if ($this->user->hasPermission('access', 'catalog/category')) {
				$catalog[] = [
					'name'     => $this->language->get('text_category'),
					'href'     => $this->url->link('catalog/category', $token),
					'icon'     => 'fa-solid fa-folder-tree',
					'children' => []
				];
			}

			if ($this->user->hasPermission('access', 'catalog/manufacturer')) {
				$catalog[] = [
					'name'     => $this->language->get('text_manufacturer'),
					'href'     => $this->url->link('catalog/manufacturer', $token),
					'icon'     => 'fa-solid fa-building',
					'children' => []
				];
			}

			if ($this->user->hasPermission('access', 'catalog/information')) {
				$catalog[] = [
					'name'     => $this->language->get('text_information'),
					'href'     => $this->url->link('catalog/information', $token),
					'icon'     => 'fa-solid fa-file-lines',
					'children' => []
				];
			}

			if ($catalog) {
				$data['menus'][] = [
					'id'       => 'menu-catalog',
					'icon'     => 'fa-solid fa-box-open',
					'name'     => $this->language->get('text_catalog'),
					'href'     => '',
					'children' => $catalog
				];
			}

			if ($this->user->hasPermission('access', 'customer/customer')) {
				$data['menus'][] = [
					'id'       => 'menu-customer',
					'icon'     => 'fa-solid fa-user-group',
					'name'     => $this->language->get('text_customer'),
					'href'     => $this->url->link('customer/customer', $token),
					'children' => []
				];
			}

			if ($this->user->hasPermission('access', 'report/report')) {
				$data['menus'][] = [
					'id'       => 'menu-report',
					'icon'     => 'fa-solid fa-chart-column',
					'name'     => $this->language->get('text_reports'),
					'href'     => $this->url->link('report/report', $token),
					'children' => []
				];
			}

			$payments = [];

			if ($this->user->hasPermission('access', 'marketplace/extension')) {
				$payments[] = [
					'name'     => $this->language->get('text_payment'),
					'href'     => $this->url->link('marketplace/extension', $token . '&type=payment'),
					'icon'     => 'fa-solid fa-credit-card',
					'children' => []
				];
				$payments[] = [
					'name'     => $this->language->get('text_shipping'),
					'href'     => $this->url->link('marketplace/extension', $token . '&type=shipping'),
					'icon'     => 'fa-solid fa-truck-fast',
					'children' => []
				];
			}

			if ($payments) {
				$data['menus'][] = [
					'id'       => 'menu-extension',
					'icon'     => 'fa-solid fa-wallet',
					'name'     => $this->language->get('text_pay_ship'),
					'href'     => '',
					'children' => $payments
				];
			}

			$system = [];

			if ($this->user->hasPermission('access', 'setting/setting')) {
				$system[] = [
					'name'     => $this->language->get('text_setting'),
					'href'     => $this->url->link('setting/store', $token),
					'icon'     => 'fa-solid fa-sliders',
					'children' => []
				];
			}

			if ($this->user->hasPermission('access', 'localisation/order_status')) {
				$system[] = [
					'name'     => $this->language->get('text_order_status'),
					'href'     => $this->url->link('localisation/order_status', $token),
					'icon'     => 'fa-solid fa-list-check',
					'children' => []
				];
			}

			if ($this->user->hasPermission('access', 'user/user')) {
				$system[] = [
					'name'     => $this->language->get('text_users'),
					'href'     => $this->url->link('user/user', $token),
					'icon'     => 'fa-solid fa-user-shield',
					'children' => []
				];
			}

			if ($this->user->hasPermission('access', 'tool/backup')) {
				$system[] = [
					'name'     => $this->language->get('text_backup'),
					'href'     => $this->url->link('tool/backup', $token),
					'icon'     => 'fa-solid fa-database',
					'children' => []
				];
			}

			if ($system) {
				$data['menus'][] = [
					'id'       => 'menu-system',
					'icon'     => 'fa-solid fa-gear',
					'name'     => $this->language->get('text_system'),
					'href'     => '',
					'children' => $system
				];
			}

			$data['statistics_status'] = false;

			return $this->load->view('common/column_left', $data);
		} else {
			return '';
		}
	}
}
