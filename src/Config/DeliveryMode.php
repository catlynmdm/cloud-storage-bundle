<?php

declare(strict_types=1);

namespace Catlyn\CloudStorageBundle\Config;

enum DeliveryMode: string
{
    // Catlyn streams files itself, works with private buckets.
    case App = 'app';
    case PublicBucket = 'public';
    case Cdn = 'cdn';
    case Signed = 'signed';
}
