<?php
// Get your TEST keys from https://dashboard.paystack.com/#/settings/developer
// Never put LIVE keys here without understanding the security implications.
define('PAYSTACK_SECRET_KEY', 'sk_test_909e44736821fcae7f35ed98d649e8c5f4e75b62');
define('PAYSTACK_PUBLIC_KEY', 'pk_test_472f81f6145e3447619a7b854b67db08a535b61e');

// Where Paystack should send the taxpayer after payment
define('PAYSTACK_CALLBACK_URL', 'https://tcmsghana.whf.bz/TCMS/taxpayer/pay_callback.php');