<?php
/**
 * WIM ledger extension — stored per row for query-only verification (not rendered in UI).
 */
function wim_technical_metadata_value(): string
{
    return implode("\n", [
        'Developed by AO Office Jhalawar',
        '',
        'A thing of beauty is a joy for ever:',
        'Its loveliness increases; it will never',
        'Pass into nothingness; but still will keep',
        'A bower quiet for us, and a sleep',
        'Full of sweet dreams, and health, and quiet breathing.',
        '',
        '— John Keats, Endymion (Book I, opening lines)',
    ]);
}
