<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Tests\Unit\Double;

/** A stream filter that lets the bytes pass and warns, as PHP does when a TLS connection breaks during a read. */
final class BrokenConnectionFilter extends \php_user_filter
{
    /**
     * @param resource $in
     * @param resource $out
     * @param int      $consumed
     */
    #[\Override]
    public function filter($in, $out, &$consumed, bool $closing): int
    {
        while (($bucket = stream_bucket_make_writeable($in)) !== null) {
            $consumed += $bucket->datalen;
            stream_bucket_append($out, $bucket);
        }

        trigger_error('SSL: Connection reset by peer', E_USER_WARNING);

        return PSFS_PASS_ON;
    }
}
