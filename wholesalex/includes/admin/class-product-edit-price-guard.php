<?php
/**
 * Keep WholesaleX prices out of product edit forms filled over admin-ajax.
 *
 * @package WholesaleX
 */

namespace WHOLESALEX\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Leave product prices unchanged while a product editor saves Quick Edit.
 *
 * WholesaleX prices products for the signed-in user on AJAX requests, so that
 * storefront AJAX such as cart fragments shows that customer's price. Quick
 * Edit also saves through admin-ajax, and WordPress then redraws the product's
 * list row. WooCommerce fills the row's hidden Quick Edit data from
 * get_regular_price() and get_sale_price(), so a price calculated for the
 * editor pre-fills the next Quick Edit form, and saving that form stores the
 * editor's wholesale price as the product's own regular or sale price.
 */
final class Product_Edit_Price_Guard {

	/**
	 * Admin-ajax actions whose responses fill product edit forms, with the
	 * nonce each request must carry. Quick Edit uses core's inline-save nonce.
	 */
	private const AJAX_ACTIONS = array(
		'inline-save' => array(
			'nonce_action' => 'inlineeditnonce',
			'nonce_field'  => '_inline_edit',
		),
	);

	/**
	 * Whether this request edits products, resolved on first use.
	 *
	 * @var bool|null
	 */
	private $is_product_edit_request = null;

	/**
	 * Register with the ignore filters of both pricing engines.
	 */
	public function __construct() {
		add_filter( 'wholesalex_ignore_dynamic_price', array( $this, 'ignore_price' ) );
		add_filter( 'wholesalex_ignore_wholesale_pricing', array( $this, 'ignore_price' ) );
	}

	/**
	 * Skip WholesaleX pricing during a product edit request.
	 *
	 * @param bool $ignore Whether another integration already skips this price.
	 * @return bool
	 */
	public function ignore_price( $ignore ) {
		return $ignore || $this->is_product_edit_request();
	}

	/**
	 * Whether a product editor is running one of the product edit actions in wp-admin.
	 *
	 * Storefront `?wc-ajax=` requests also count as AJAX but are not admin
	 * requests, so a shopper cannot switch pricing off by adding an action.
	 *
	 * @return bool
	 */
	public function is_product_edit_request(): bool {
		if ( null === $this->is_product_edit_request ) {
			$this->is_product_edit_request = wp_doing_ajax() && is_admin() && current_user_can( 'edit_products' ) && $this->has_verified_edit_action();
		}

		return $this->is_product_edit_request;
	}

	/**
	 * Whether the request names a product edit action and carries a valid nonce for it.
	 *
	 * @return bool
	 */
	private function has_verified_edit_action(): bool {
		foreach ( $this->get_ajax_actions() as $action => $nonce ) {
			if ( ! is_string( $action ) || ! is_array( $nonce ) || ! isset( $nonce['nonce_action'], $nonce['nonce_field'] ) || ! is_string( $nonce['nonce_action'] ) || ! is_string( $nonce['nonce_field'] ) ) {
				continue;
			}

			$field = $nonce['nonce_field'];
			if ( ! isset( $_REQUEST[ $field ] ) || ! is_string( $_REQUEST[ $field ] ) ) {
				continue;
			}

			if ( ! wp_verify_nonce( sanitize_key( wp_unslash( $_REQUEST[ $field ] ) ), $nonce['nonce_action'] ) ) {
				continue;
			}

			if ( isset( $_REQUEST['action'] ) && $action === $_REQUEST['action'] ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Admin-ajax actions that fill product edit forms, keyed by action name.
	 *
	 * @return array
	 */
	private function get_ajax_actions(): array {
		/**
		 * Filter the admin-ajax actions during which WholesaleX leaves product prices unchanged.
		 *
		 * Add an action when its response fills a product edit form with product
		 * prices, for example a bulk editor's grid. Each action names the nonce
		 * its requests carry; requests without a valid nonce keep WholesaleX pricing.
		 *
		 * @since 3.2.4
		 *
		 * @param array $actions Map of action name => array( 'nonce_action' => string, 'nonce_field' => string ).
		 */
		return (array) apply_filters( 'wholesalex_product_edit_ajax_actions', self::AJAX_ACTIONS );
	}
}
