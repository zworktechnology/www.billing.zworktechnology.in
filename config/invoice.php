<?php

return [

    /* Printed on every invoice. The address, phone, email and GSTIN come from the branch. */
    'company' => 'Zwork Technology',
    'tagline' => 'Way to your digital dream',
    'website' => 'www.zworktechnology.com',

    /* The message a new proforma invoice starts with. It can be changed on each one. */
    'message' => 'Your continued support means the world to us. We look forward to the opportunity to collaborate with you again in the future and assist you with your service needs. Should you have any questions or require further assistance, please do not hesitate to reach out to us.',

    /* What a new line starts with. */
    'hsn' => '998313',
    'tax_rate' => 18,

    'tax_rates' => [0, 5, 18, 40],

    /* Key: printed after the quantity ("15 D"). */
    'units' => ['Nos' => 'Nos', 'H' => 'Hours', 'D' => 'Days', 'M' => 'Months', 'Y' => 'Years', 'Lot' => 'Lot'],

];
