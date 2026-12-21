<?php

declare(strict_types=1);

// Fraud & risk › Risk rules › BD Courier (rule 24e, audit FU-R1).
return [
    'bdcourier_host' => 'Use BD Courier\'s own https address (:hosts). The key and customers\' phone numbers are sent there.',
    'bdcourier_key_for_new_url' => 'Enter the API key again to use a different address: the saved key is only sent to the address it was saved with.',
];
