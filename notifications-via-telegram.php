<?php
/*
Plugin Name: Notifications via Telegram
Description: Send Telegram messages to the site admin.
Plugin URI: https://www.damiencarbery.com/
Author: Damien Carbery
Author URI: https://www.damiencarbery.com
License: GPL v3 or later
License URI: https://www.gnu.org/licenses/gpl-3.0.html
Text Domain: notifications-via-telegram
Domain Path: /languages
Version: 0.1.20260225
*/

declare(strict_types=1);


defined( 'ABSPATH' ) || exit;


// Code inspired by a Sucuri post about how Telegram has been (mis)used by hackers.
// https://blog.sucuri.net/2024/05/telegrams-role-website-malware.html
// My code uses Telegram for legitimate purposes.


class NotificationsViaTelegram {
	private $nonce_name;
	private $chat_id_option;
	private $bot_token_option;


	// Returns an instance of this class. 
	public static function get_instance() {
		if ( null == self::$instance ) {
			self::$instance = new self;
		} 
		return self::$instance;
	}


	// Initialize the plugin variables.
	public function __construct() {
		$this->nonce_name = 'send-telegram-message';
		$this->chat_id_option = 'nvt_chat_id';
		$this->bot_token_option = 'nvt_bot_token';

		$this->init();
	}


	// Set up WordPress specfic actions.
	public function init() {
		add_action( 'admin_init', array( $this, 'telegram_settings_section' ) );
		add_action( 'admin_menu', array( $this, 'send_telegram_msg_menu' ) );

		// The "Send Telegram message" form 'action' is 'send_telegram_message'.
		add_action( 'admin_post_send_telegram_message', array( $this, 'send_submitted_message' ) );
	}


	// Use cURL to send the message via telegram.
	public function send_telegram_message( $message ) {
		$chat_id = get_option( $this->chat_id_option );
		$bot_token = get_option( $this->bot_token_option );

		if ( empty( $chat_id ) || empty( $bot_token ) ) {
			return false;
		}
		$url = "https://api.telegram.org/bot{$bot_token}/sendMessage";
		$data = array( 'chat_id' => $chat_id, 'text' => $message );

		$ch = curl_init( $url );
		curl_setopt( $ch, CURLOPT_POST, 1 );
		curl_setopt( $ch, CURLOPT_POSTFIELDS, http_build_query( $data ) );
		curl_setopt( $ch, CURLOPT_RETURNTRANSFER, true );
		curl_setopt( $ch, CURLOPT_HEADER, false );
		curl_setopt( $ch, CURLOPT_VERBOSE, true );
		curl_setopt( $ch, CURLOPT_SSL_VERIFYPEER, false );

		$r = curl_exec( $ch );
		curl_close( $ch );

		$response = json_decode( $r, true );

		if ( is_array( $response ) && isset( $response['ok'] ) ) {
			return $response['ok'];
		}
		else {
			return false;
		}
	}


	// Send the message submitted through the admin page form. Append the current user's name.
	public function send_submitted_message() {
		if ( wp_verify_nonce( $_POST[ $this->nonce_name ], plugin_basename( __FILE__ ) ) ) {
			if ( !empty( trim( $_REQUEST['message'] ) ) ) {
				// Append name of user that sent the message.
				$current_user = wp_get_current_user();
				$message = sprintf( '%s - from %s', wp_unslash( $_REQUEST['message'] ), esc_html( $current_user->user_login ) );
				// ToDo: Consider whether adding a timestamp is necessary.

				$response = $this->send_telegram_message( $message );

				if ( $response && true == $response ) {
					wp_safe_redirect( esc_url_raw( add_query_arg( 'status', 'success', $_REQUEST['_wp_http_referer'] ) ) );
				}
				else {
					wp_safe_redirect( esc_url_raw( add_query_arg( 'status', __( 'Error sending message', 'notifications-via-telegram' ), $_REQUEST['_wp_http_referer'] ) ) );
				}
			}
			else {
				wp_safe_redirect( esc_url_raw( add_query_arg( 'status', __( 'Message was empty.', 'notifications-via-telegram' ), $_REQUEST['_wp_http_referer'] ) ) );
			}
		}
		else {
			wp_safe_redirect( esc_url_raw( add_query_arg( 'status', 'nonce_error', $_REQUEST['_wp_http_referer'] ) ) );
		}
	}


	public function telegram_settings_section() {
		add_settings_section( 'notifications-telegram', __( 'Notifications via Telegram', 'notifications-via-telegram' ), array( $this, 'settings_section_callback' ), 'general' );
		// Add two text fields.
		add_settings_field( $this->bot_token_option, __( 'Bot token', 'notifications-via-telegram' ), array( $this, 'settings_field_callback' ), 'general', 'notifications-telegram', array( 'name' => $this->bot_token_option, 'label_for' => $this->bot_token_option, 'placeholder' => __( 'Enter bot token', 'notifications-via-telegram' ) ) );
		add_settings_field( $this->chat_id_option, __( 'Chat ID', 'notifications-via-telegram' ), array( $this, 'settings_field_callback' ), 'general', 'notifications-telegram', array( 'name' => $this->chat_id_option, 'label_for' => $this->chat_id_option, 'placeholder' => __( 'Enter chat ID', 'notifications-via-telegram' ) ) );

		register_setting( 'general', $this->bot_token_option, array( 'sanitize_callback' => 'sanitize_text_field', 'show_in_rest' => false, 'default' => '' ) );
		register_setting( 'general', $this->chat_id_option, array( 'sanitize_callback' => 'sanitize_text_field', 'show_in_rest' => false, 'default' => '' ) );
	}


	public function settings_section_callback() {
		echo '<p>', __( 'Enter the Chat ID and Bot token.', 'notifications-via-telegram' ), '</p>';
		echo '<p>', sprintf( __( 'To get the bot token you can follow the <a href="%s">official instructions to create a bot and get its token</a>.', 'notifications-via-telegram' ), 'https://core.telegram.org/bots/features#creating-a-new-bot' ), '</p>';
	}


	public function settings_field_callback( $args ) {
		$option_value = get_option( $args['name'] );
		printf( '<input type="text" name="%s" id="%s" value="%s" placeholder="%s" />', $args['name'], $args['name'], $option_value, $args['placeholder'] );
	}


	public function send_telegram_msg_menu() {
		add_management_page( __( 'Send Telegram message', 'notifications-via-telegram' ), __( 'Send Telegram message', 'notifications-via-telegram' ), 'manage_options', 'notifications-via-telegram', array( $this, 'send_telegram_message_form' ) );
	}

	public function send_telegram_message_form() {
		// Check whether the chat id and bot tokens are set up before displaying the form.
		$chat_id = get_option( $this->chat_id_option );
		$bot_token = get_option( $this->bot_token_option );
	?>
	<div class="wrap">
		<h2>Send Telegram message</h2>
		<?php
		if ( isset( $_GET['status'] ) ) {
			if ( 'success' == $_GET['status'] ) {
				$status = 'success';
				$message = __( 'The message was sent.', 'notifications-via-telegram' );
				printf( '<div class="notice notice-%s settings-error is-dismissible"><p><strong>%s</strong></p></div>', $status, $message );
			}
			elseif ( 'nonce_error' == $_GET['status'] ) {
				$status = 'error';
				$message = __( 'Nonce error. The message was not sent.', 'notifications-via-telegram' );
				printf( '<div class="notice notice-%s settings-error is-dismissible"><p><strong>%s</strong></p></div>', $status, $message );
			}
			else {
				$status = 'error';
				printf( '<div class="notice notice-%s settings-error is-dismissible"><p><strong>%s</strong></p></div>', $status, esc_html( $_GET['status'] ) );
			}
		}
		?>
		<p><?php echo __( 'Send a message to the website admin via the registered Telegram bot.', 'notifications-via-telegram' ); ?></p>
	<?php if ( empty( $chat_id ) || empty( $bot_token ) ) { ?>
		<p>ToDo: Include instructions to find and enter chat ID and bot token info.</p>
	<?php } else { ?>
		<form class="send-message" action="<?php echo esc_url( admin_url('admin-post.php') ); ?>" method="post">
		<textarea name="message" rows="3" cols="30"></textarea>
		<input type="hidden" name="action" value="send_telegram_message" />
		<?php wp_nonce_field( plugin_basename(__FILE__), $this->nonce_name ); ?>
		<p><button id="submit" class="button button-primary" type="submit"><?php echo __( 'Send message', 'notifications-via-telegram' ); ?></button></p>
		</form>
	<?php
	}
	?>
	</div>
	<?php
	}
}

$NotificationsViaTelegram = new NotificationsViaTelegram();


// A non-class function to simplify sending a message.
function nvt_send_message( $message ) {
	global $NotificationsViaTelegram;

	return $NotificationsViaTelegram->send_telegram_message( $message );
}


//add_action( 'wp_head', 'send_nivt_message_on_page_one' );
function send_nivt_message_on_page_one() {
	if ( is_page( 'one' ) ) {
		$message = 'This is page One.';
		nvt_send_message( $message );
	}
}


add_filter( 'rest_post_search_query', 'nvt_rest_post_search_query', 10, 2 );
function nvt_rest_post_search_query( $query_args, $request ) {
	$query_args['post_type'] = array( 'post', 'dcwd_simple_download' );

	return $query_args;
}