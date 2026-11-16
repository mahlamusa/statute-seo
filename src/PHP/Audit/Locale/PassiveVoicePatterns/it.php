<?php
/**
 * Italian passive voice detection patterns.
 *
 * @since 1.0.0
 *
 * @return string[]
 */
defined( 'ABSPATH' ) || exit;

return array(
    '\b(è|sono|era|erano|essere|stato|essendo)\s+\w+ato\b',
    '\b(è|sono|era|erano|essere|stato|essendo)\s+\w+ito\b',
    '\b(è|sono|era|erano|essere|stato|essendo)\s+\w+ata\b',
    '\b(è|sono|era|erano|essere|stato|essendo)\s+\w+ita\b',
    '\bè\s+stato\s+\w+ato\b',
    '\bsono\s+stati\s+\w+ati\b',
    '\bviene\s+\w+ato\b',
    '\bvengono\s+\w+ati\b',
    '\bsi\s+\w+(a|ò|ano|arono)\b',
);
