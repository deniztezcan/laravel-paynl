<?php

return [
    'tokenCode' 	=> env('PAYNL_TOKENCODE', 'AT-####-####'),
    'apiToken' 	 => env('PAYNL_APITOKEN', '****************************************'),
    'serviceId' 	=> env('PAYNL_SERVICEID', 'SL-####-####'),
    'testMode' 	 => env('PAYNL_TESTMODE', 'SL-####-####'),

    'core' => env('PAYNL_CORE', 'https://connect.pay.nl'),
];
