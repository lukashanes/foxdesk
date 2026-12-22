<?php

function is_demo_mode(): bool
{
    return getenv('FOXDESK_DEMO_MODE') === '1';
}
