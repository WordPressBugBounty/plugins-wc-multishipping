<?php
defined( 'ABSPATH' ) || exit;

do_action( 'woocommerce_email_header', $email_heading, $email );
?>
<p><?php printf( esc_html__( 'Bonjour %s,', 'wc-multishipping' ), esc_html( $order->get_billing_first_name() ) ); ?></p>
<p><?php printf( esc_html__( 'L’étiquette Relais Colis de votre commande %s a été générée.', 'wc-multishipping' ), esc_html( $order->get_order_number() ) ); ?></p>
<p><a href="<?php echo esc_url( $tracking_url ); ?>"><?php esc_html_e( 'Suivre mon colis', 'wc-multishipping' ); ?></a></p>
<?php
do_action( 'woocommerce_email_footer', $email );
