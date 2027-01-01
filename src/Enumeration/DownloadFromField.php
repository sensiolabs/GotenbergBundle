<?php

namespace Sensiolabs\GotenbergBundle\Enumeration;

/**
 * @deprecated since sensiolabs/gotenberg-bundle 1.5, like the "field" option of "downloadFrom()". It will be removed in 2.0.
 */
enum DownloadFromField: string
{
    case RegularFile = '';
    case Watermark = 'watermark';
    case Stamp = 'stamp';
    case Embedded = 'embedded';
}
