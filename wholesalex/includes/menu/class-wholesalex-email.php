<?php
/**
 * WholesaleX Email Template
 *
 * @package WHOLESALEX
 * @since 1.0.0
 */

namespace WHOLESALEX;

defined( 'ABSPATH' ) || exit;

/**
 * WholesaleX Email Class
 */
class WHOLESALEX_Email {
	/**
	 * Constructor
	 */
	public function __construct() {
		add_action( 'rest_api_init', array( $this, 'register_email_template_restapi' ) );

		add_filter( 'wholealex_email_footer_text', array( $this, 'replace_email_footer_smart_tags' ) );

		add_filter( 'woocommerce_email_classes', array( $this, 'wholesalex_add_email_classes' ) );

		add_filter( 'woocommerce_email_actions', array( $this, 'wholesalex_add_email_actions' ) );

		add_filter( 'woocommerce_prepare_email_for_preview', array( __CLASS__, 'prepare_email_for_preview' ) );
	}

	/**
	 * Give WholesaleX emails sample data in the WooCommerce email preview.
	 *
	 * WooCommerce 9.6+ previews every email with a sample order only. WholesaleX
	 * emails are about a user account and their templates look that user up, so
	 * without this the preview shows PHP warnings, or a fatal error for the
	 * profile update email. The admin viewing the preview stands in for the
	 * user. Only the in-memory email object changes: nothing is saved or sent,
	 * and real sends still set their own data in trigger().
	 *
	 * @param \WC_Email $email Email being previewed.
	 * @return \WC_Email
	 */
	public static function prepare_email_for_preview( $email ) {
		$preview_emails = array(
			WholesaleX_New_User_Auto_Approved_Email::class,
			WholesaleX_Admin_New_User_Notification_Email::class,
			WholesaleX_New_User_Verification_Email::class,
			WholesaleX_New_User_Pending_For_Approval_Email::class,
			WholesaleX_Admin_New_User_Awating_Approval_Notification_Email::class,
			WholesaleX_New_User_Approved_Email::class,
			WholesaleX_New_User_Verified_Email::class,
			WholesaleX_New_User_Rejected_Email::class,
			WholesaleX_User_Profile_Update_Notification_Email::class,
		);
		if ( ! is_object( $email ) || ! in_array( get_class( $email ), $preview_emails, true ) ) {
			return $email;
		}

		$user = wp_get_current_user();
		if ( ! $user->exists() ) {
			return $email;
		}

		$email->user_login = $user->user_login;
		$email->user_email = $user->user_email;

		if ( $email instanceof WholesaleX_New_User_Verification_Email ) {
			// The real link carries the user's one-time confirmation code.
			$email->confirmation_url = wc_get_page_permalink( 'myaccount' );
		}

		if ( $email instanceof WholesaleX_User_Profile_Update_Notification_Email ) {
			// Same label the profile screen sends when an admin changes profile settings.
			$email->updated_data = array( __( 'Profile Settings', 'wholesalex' ) );
		}

		return $email;
	}

	/**
	 * Add WholesaleX Email Classes
	 *
	 * @param array $email_classes WC email classes.
	 * @return array
	 */
	public function wholesalex_add_email_classes( $email_classes ) {
		$email_classes['WholesaleX_New_User_Auto_Approved_Email']                       = include WHOLESALEX_PATH . '/includes/emails/class-wholesalex-new-user-auto-approved.php';
		$email_classes['WholesaleX_Admin_New_User_Notification_Email']                  = include WHOLESALEX_PATH . '/includes/emails/class-wholesalex-new-user-registered.php';
		$email_classes['WholesaleX_New_User_Verification_Email']                        = include WHOLESALEX_PATH . '/includes/emails/class-wholesalex-new-user-verification.php';
		$email_classes['WholesaleX_New_User_Pending_For_Approval_Email']                = include WHOLESALEX_PATH . '/includes/emails/class-wholesalex-new-user-pending-for-approval.php';
		$email_classes['WholesaleX_Admin_New_User_Awating_Approval_Notification_Email'] = include WHOLESALEX_PATH . '/includes/emails/class-wholesalex-new-user-approval-require.php';
		$email_classes['WholesaleX_New_User_Approved_Email']                            = include WHOLESALEX_PATH . '/includes/emails/class-wholesalex-new-user-approved.php';
		$email_classes['WholesaleX_New_User_Verified_Email']                            = include WHOLESALEX_PATH . '/includes/emails/class-wholesalex-new-user-email-verified.php';
		$email_classes['WholesaleX_New_User_Rejected_Email']                            = include WHOLESALEX_PATH . '/includes/emails/class-wholesalex-new-user-rejected.php';
		$email_classes['WholesaleX_User_Profile_Update_Notification_Email']             = include WHOLESALEX_PATH . '/includes/emails/class-wholesalex-user-update.php';
		return $email_classes;
	}

	/**
	 * Add Email Actions
	 *
	 * @param array $actions Email Actions.
	 * @return array
	 */
	public function wholesalex_add_email_actions( $actions ) {
		$actions[] = 'wholesalex_registration_form_user_status_auto_approve';
		$actions[] = 'wholesalex_user_email_confirmation';
		$actions[] = 'wholesalex_registration_form_user_status_admin_approve';
		$actions[] = 'wholesalex_set_status_active';
		$actions[] = 'wholesalex_set_status_reject';
		$actions[] = 'wholesalex_user_email_verified';
		$actions[] = 'wholesalex_user_profile_update_notify';
		return $actions;
	}


	/**
	 * Register Email template rest api
	 *
	 * @return void
	 */
	public function register_email_template_restapi() {
		register_rest_route(
			'wholesalex/v1',
			'/email_templates/',
			array(
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'email_template_rest_callback' ),
					'permission_callback' => function () {
						return current_user_can( apply_filters( 'wholesalex_capability_access', 'manage_options' ) );
					},
					'args'                => array(),
				),
			)
		);
	}

	/**
	 * Sanitize Multiple Email Fields
	 *
	 * @param string $emails Emails.
	 * @return array
	 */
	public function sanitize_multiple_email_fields( $emails ) {
		return self::sanitize_recipients( $emails );
	}

	/**
	 * Keep only valid addresses from a comma-separated recipient list.
	 *
	 * @param mixed $emails Comma-separated email addresses.
	 * @return string
	 */
	public static function sanitize_recipients( $emails ) {
		$recipients = array_map( 'trim', explode( ',', is_string( $emails ) ? $emails : '' ) );
		$recipients = array_filter( $recipients, 'is_email' );
		return implode( ', ', $recipients );
	}

	/**
	 * Turn one WholesaleX email on or off. Shared by the Email Templates screen
	 * and the AI tools.
	 *
	 * @param string $template_name Email template ID.
	 * @param string $status        "yes" or "no".
	 * @return true|\WP_Error
	 */
	public static function set_template_status( string $template_name, string $status ) {
		$valid = self::validate_template_change( $template_name, array( 'enabled' => $status ) );
		if ( is_wp_error( $valid ) ) {
			return $valid;
		}
		$template_key_name            = 'woocommerce_' . $template_name . '_settings';
		$template_settings            = (array) get_option( $template_key_name, array() );
		$template_settings['enabled'] = $status;
		update_option( $template_key_name, $template_settings );
		return true;
	}

	/**
	 * Validate an email change without writing, for settings batch preflight.
	 *
	 * @param string $template_name Email template ID.
	 * @param array  $changes       Proposed template parts.
	 * @return true|\WP_Error
	 */
	public static function validate_template_change( string $template_name, array $changes ) {
		if ( ! self::is_template_addon_enabled( $template_name ) ) {
			return new \WP_Error( 'wholesalex_email_addon_disabled', __( 'Enable the required add-on before changing this email.', 'wholesalex' ) );
		}
		if ( ! isset( self::get_email_templates()[ $template_name ] ) || ( isset( $changes['enabled'] ) && ! in_array( $changes['enabled'], array( 'yes', 'no' ), true ) ) ) {
			return new \WP_Error( 'wholesalex_email_invalid', __( 'Unknown email or status.', 'wholesalex' ) );
		}
		return true;
	}

	/**
	 * Save the recipient, subject, heading, additional content or type of one
	 * WholesaleX email. Only the given parts change. Shared by the Email
	 * Templates screen and the AI tools.
	 *
	 * @param string $template_name Email template ID.
	 * @param array  $template      Parts to change.
	 * @return true|\WP_Error
	 */
	public static function update_template( string $template_name, array $template ) {
		$valid = self::validate_template_change( $template_name, $template );
		if ( is_wp_error( $valid ) ) {
			return $valid;
		}
		$template_key_name = 'woocommerce_' . $template_name . '_settings';
		$template_settings = (array) get_option( $template_key_name, array() );
		if ( isset( $template['recipient'] ) ) {
			$template_settings['recipient'] = self::sanitize_recipients( $template['recipient'] );
		}
		foreach ( array( 'subject', 'heading', 'additional_content', 'email_type' ) as $part ) {
			if ( isset( $template[ $part ] ) ) {
				$template_settings[ $part ] = wp_kses_post( $template[ $part ] );
			}
		}
		update_option( $template_key_name, $template_settings );
		return true;
	}

	/**
	 * Email Template Rest API Callback
	 *
	 * @param object $server Server.
	 * @return void
	 */
	public function email_template_rest_callback( $server ) {
		$post = $server->get_params();
		if ( ! isset( $post['nonce'] ) || ! is_string( $post['nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $post['nonce'] ) ), 'wholesalex-registration' ) ) {
			return;
		}

		$type = isset( $post['type'] ) ? sanitize_text_field( $post['type'] ) : '';

		$response = array(
			'status' => false,
			'data'   => array(),
		);

		switch ( $type ) {
			case 'get':
				$response['status'] = true;
				$response['data']   = self::get_email_templates();
				break;
			case 'update_status':
				$template_name = isset( $post['template_name'] ) && is_string( $post['template_name'] ) ? sanitize_text_field( $post['template_name'] ) : '';
				$status        = isset( $post['enabled'] ) && is_string( $post['enabled'] ) ? sanitize_text_field( $post['enabled'] ) : '';
				$updated       = self::set_template_status( $template_name, $status );
				if ( is_wp_error( $updated ) && 'wholesalex_email_addon_disabled' === $updated->get_error_code() ) {
					$response['data'] = $updated->get_error_message();
				} elseif ( true === $updated ) {
					$response['status']       = true;
					$response['template_key'] = $template_name;
					$response['enabled']      = $status;
					$response['data']         = 'yes' === $status ? __( 'Successfully enabled', 'wholesalex' ) : __( 'Successfully disabled', 'wholesalex' );
				}
				break;
			case 'save_template':
				$template_name = isset( $post['template_name'] ) && is_string( $post['template_name'] ) ? sanitize_text_field( $post['template_name'] ) : '';
				$updated       = isset( $post['template'] ) && is_array( $post['template'] ) ? self::update_template( $template_name, $post['template'] ) : null;
				if ( ! self::is_template_addon_enabled( $template_name ) ) {
					$response['data'] = __( 'Enable the required add-on before changing this email.', 'wholesalex' );
				} elseif ( true === $updated ) {
					$response['status'] = true;
					$response['data']   = __( 'Success', 'wholesalex' );
				}
				break;

			default:
				// code...
				break;
		}

		wp_send_json( $response );
	}

	/**
	 * Check whether the add-on required by an email template is enabled.
	 *
	 * @param string $template_name Email template ID.
	 * @return bool
	 */
	private static function is_template_addon_enabled( $template_name ) {
		return 0 === strpos( $template_name, 'wholesalex_new_user_' ) || 0 === strpos( $template_name, 'wholesalex_registration_' ) || 0 === strpos( $template_name, 'wholesalex_user_profile_' );
	}

	/**
	 * Get All WholesaleX Email Templates
	 *
	 * @return array
	 */
	public static function get_email_templates() {
		$admin_email_template_ids = array(
			'wholesalex_new_user_approval_required',
			'wholesalex_new_user_registered',
		);

		$templates_ids = apply_filters(
			'wholesalex_email_templates',
			array(
				'wholesalex_new_user_approval_required'  => array(
					'enabled'            => 'yes',
					'subject'            => __( 'A New user registered and awaiting your approval.', 'wholesalex' ),
					'heading'            => __( 'A New user registered and awaiting your approval.', 'wholesalex' ),
					'additional_content' => __( 'We look forward to seeing you soon.', 'wholesalex' ),
					'email_type'         => 'html',
					/* translators: %s: Plugin Name */
					'title'              => sprintf( __( '%s: New User Approval Required', 'wholesalex' ), wholesalex()->get_plugin_name() ),
					'smart_tags'         => array(
						'{date}'       => __( 'Show The Current Date', 'wholesalex' ),
						'{admin_name}' => __( 'Show Site Admin Name', 'wholesalex' ),
						'{site_name}'  => __( 'Show Site Name', 'wholesalex' ),
					),
				),
				'wholesalex_new_user_approved'           => array(
					'enabled'            => 'yes',
					/* translators: %s Site Title */
					'subject'            => sprintf( __( 'Your %s Registration Request Approved', 'wholesalex' ), '{site_title}' ),
					/* translators: %s Site Title */
					'heading'            => sprintf( __( 'Your %s Registration Request Approved', 'wholesalex' ), '{site_title}' ),
					'additional_content' => '',
					'email_type'         => 'html',
					/* translators: %s: Plugin Name */
					'title'              => sprintf( __( '%s: Registration Approve', 'wholesalex' ), wholesalex()->get_plugin_name() ),
					'smart_tags'         => array(
						'{date}'       => __( 'Show The Current Date', 'wholesalex' ),
						'{admin_name}' => __( 'Show Site Admin Name', 'wholesalex' ),
						'{site_name}'  => __( 'Show Site Name', 'wholesalex' ),
					),
				),
				'wholesalex_new_user_auto_approve'       => array(
					'enabled'            => 'yes',
					/* translators: %s Site Title */
					'subject'            => sprintf( __( 'Your %s account successfully created!', 'wholesalex' ), '{site_title}' ),
					/* translators: %s Site Title */
					'heading'            => sprintf( __( 'Welcome to %s', 'wholesalex' ), '{site_title}' ),
					'additional_content' => '',
					'email_type'         => 'html',
					/* translators: %s: Plugin Name */
					'title'              => sprintf( __( '%s: New User (Auto Approved)', 'wholesalex' ), wholesalex()->get_plugin_name() ),
					'smart_tags'         => array(
						'{date}'       => __( 'Show The Current Date', 'wholesalex' ),
						'{admin_name}' => __( 'Show Site Admin Name', 'wholesalex' ),
						'{site_name}'  => __( 'Show Site Name', 'wholesalex' ),
					),
				),
				'wholesalex_new_user_email_verified'     => array(
					'enabled'            => 'yes',
					'subject'            => __( 'Congratulations! Your Account is Now Verified and Approved', 'wholesalex' ),
					'heading'            => __( 'Congratulations! Your Account is Now Verified and Approved', 'wholesalex' ),
					'additional_content' => '',
					'email_type'         => 'html',
					/* translators: %s: Plugin Name */
					'title'              => sprintf( __( '%s: Email Verified', 'wholesalex' ), wholesalex()->get_plugin_name() ),
					'smart_tags'         => array(
						'{date}'       => __( 'Show The Current Date', 'wholesalex' ),
						'{admin_name}' => __( 'Show Site Admin Name', 'wholesalex' ),
						'{site_name}'  => __( 'Show Site Name', 'wholesalex' ),
					),
				),
				'wholesalex_registration_pending'        => array(
					'enabled'            => 'yes',
					'subject'            => __( 'Registration Request Received', 'wholesalex' ),
					'heading'            => __( 'Registration Request Received', 'wholesalex' ),
					'additional_content' => '',
					'email_type'         => 'html',
					/* translators: %s: Plugin Name */
					'title'              => sprintf( __( '%s: Registration Pending For Approval', 'wholesalex' ), wholesalex()->get_plugin_name() ),
					'smart_tags'         => array(
						'{date}'       => __( 'Show The Current Date', 'wholesalex' ),
						'{admin_name}' => __( 'Show Site Admin Name', 'wholesalex' ),
						'{site_name}'  => __( 'Show Site Name', 'wholesalex' ),
					),
				),
				'wholesalex_new_user_registered'         => array(
					'enabled'            => 'yes',
					'subject'            => __( 'A New User Has been registered', 'wholesalex' ),
					'heading'            => __( 'A New User Has been registered', 'wholesalex' ),
					'additional_content' => '',
					'email_type'         => 'html',
					/* translators: %s: Plugin Name */
					'title'              => sprintf( __( '%s: New User Registered', 'wholesalex' ), wholesalex()->get_plugin_name() ),
					'smart_tags'         => array(
						'{date}'       => __( 'Show The Current Date', 'wholesalex' ),
						'{admin_name}' => __( 'Show Site Admin Name', 'wholesalex' ),
						'{site_name}'  => __( 'Show Site Name', 'wholesalex' ),
					),
				),
				'wholesalex_registration_rejected'       => array(
					'enabled'            => 'yes',
					/* translators: %s Site Title */
					'subject'            => sprintf( __( 'Your %s Registration Request Rejected', 'wholesalex' ), '{site_title}' ),
					/* translators: %s Site Title */
					'heading'            => sprintf( __( 'Your %s Registration Request Rejected', 'wholesalex' ), '{site_title}' ),
					'additional_content' => '',
					'email_type'         => 'html',
					/* translators: %s: Plugin Name */
					'title'              => sprintf( __( '%s: Registration Rejected', 'wholesalex' ), wholesalex()->get_plugin_name() ),
					'smart_tags'         => array(
						'{date}'       => __( 'Show The Current Date', 'wholesalex' ),
						'{admin_name}' => __( 'Show Site Admin Name', 'wholesalex' ),
						'{site_name}'  => __( 'Show Site Name', 'wholesalex' ),
					),

				),
				'wholesalex_new_user_email_verification' => array(
					'enabled'            => 'yes',
					'subject'            => __( 'Account Registration Confirmation - Action Required', 'wholesalex' ),
					'heading'            => __( 'Account Registration Confirmation - Action Required', 'wholesalex' ),
					'additional_content' => '',
					'email_type'         => 'html',
					/* translators: %s: Plugin Name */
					'title'              => sprintf( __( '%s: Email Verification', 'wholesalex' ), wholesalex()->get_plugin_name() ),
					'smart_tags'         => array(
						'{date}'       => __( 'Show The Current Date', 'wholesalex' ),
						'{admin_name}' => __( 'Show Site Admin Name', 'wholesalex' ),
						'{site_name}'  => __( 'Show Site Name', 'wholesalex' ),
					),

				),

			)
		);

		$templates_data = array();
		$email_sections = array();
		foreach ( WC()->mailer()->get_emails() as $email_key => $email ) {
			$email_sections[ $email->id ] = strtolower( $email_key );
		}

		foreach ( $templates_ids as $template_id => $template ) {
			if ( ! self::is_template_addon_enabled( $template_id ) ) {
				continue;
			}
			$template_key_name = 'woocommerce_' . $template_id . '_settings';
			$template_settings = get_option( $template_key_name, $template );

			if ( in_array( $template_id, $admin_email_template_ids, true ) ) {
				$template['recipient'] = get_option( 'admin_email' );
			}

			$templates_data[ $template_id ]             = wp_parse_args( $template_settings, $template );
			$templates_data[ $template_id ]['edit_url'] = admin_url(
				'admin.php?page=wc-settings&tab=email' .
				( isset( $email_sections[ $template_id ] ) ? '&section=' . rawurlencode( $email_sections[ $template_id ] ) : '' )
			);

		}

		return $templates_data;
	}

	/**
	 * Save Email Template
	 *
	 * @param string $template_name Email Template Name.
	 * @param array  $template Email Tamplate.
	 * @return void
	 */
	public function save_email_template( $template_name, $template ) {
		$saved_templates                   = get_option( '__wholesalex_email_templates', array() );
		$saved_templates[ $template_name ] = $template;
		update_option( '__wholesalex_email_templates', $saved_templates );
	}

	/**
	 * Email Page Content
	 *
	 * @return void
	 */
	public static function email_page_content() {
		wp_enqueue_script( 'whx_email_templates' );
		wp_enqueue_style( 'whx_email_templates' );

		wp_localize_script(
			'whx_email_templates',
			'whx_email_templates',
			array(
				'i18n' => array(),
			)
		);
		?>
			<div id='wholesalex_email_templates_root'></div>
		<?php
	}


	/**
	 * Replace Email Footer Smart Tag
	 *
	 * @param string $new_string Tag.
	 * @return string
	 */
	public function replace_email_footer_smart_tags( $new_string ) {
		$domain = wp_parse_url( home_url(), PHP_URL_HOST );

		return str_replace(
			array(
				'{site_title}',
				'{site_address}',
				'{site_url}',
				'{woocommerce}',
				'{WooCommerce}',
			),
			array(
				wp_specialchars_decode( get_option( 'blogname' ), ENT_QUOTES ),
				$domain,
				$domain,
				'<a class="wsx-link" href="https://woocommerce.com">WooCommerce</a>',
				'<a class="wsx-link" href="https://woocommerce.com">WooCommerce</a>',
			),
			$new_string
		);
	}
}
