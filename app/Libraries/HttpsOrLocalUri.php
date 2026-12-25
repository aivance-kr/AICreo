<?php

declare(strict_types=1);

namespace App\Libraries;

use HTMLPurifier_AttrDef_URI;
use HTMLPurifier_Config;
use HTMLPurifier_Context;

/**
 * HTMLPurifier 의 URI 검증을 거친 뒤 https 주소와 호스트 없는 사이트 내부 경로만 남기는 속성 정의.
 */
final class HttpsOrLocalUri extends HTMLPurifier_AttrDef_URI
{
    /**
     * @param string               $uri
     * @param HTMLPurifier_Config  $config
     * @param HTMLPurifier_Context $context
     *
     * @return bool|string
     */
    public function validate($uri, $config, $context)
    {
        $clean = parent::validate($uri, $config, $context);
        if (! is_string($clean)) {
            return false;
        }

        $parsed = $this->parser->parse($clean);
        if ($parsed === false) {
            return false;
        }

        $isLocal = $parsed->scheme === null && $parsed->host === null;

        return $isLocal || ($parsed->scheme === 'https' && $parsed->host !== null) ? $clean : false;
    }
}
