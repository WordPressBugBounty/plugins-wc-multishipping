<?php
defined( 'ABSPATH' ) || exit;

echo wp_strip_all_tags( $email_heading ) . "\n\n";
printf( esc_html__( 'Suivre la commande %s', 'wc-multishipping' ), esc_html( $order->get_order_number() ) );
echo "\n" . esc_url_raw( $tracking_url ) . "\n";
