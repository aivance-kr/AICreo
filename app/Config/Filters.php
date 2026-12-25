<?php

declare(strict_types=1);

namespace Config;

use App\Filters\AuthFilter;
use App\Filters\BlockedIpFilter;
use App\Filters\DemoGuardFilter;
use App\Filters\EntitlementFilter;
use App\Filters\LocaleFilter;
use App\Filters\RedirectFilter;
use App\Filters\SecurityHeadersFilter;
use App\Filters\StaleSessionFilter;
use App\Filters\VisitLogFilter;
use CodeIgniter\Config\BaseConfig;
use CodeIgniter\Filters\CSRF;
use CodeIgniter\Filters\DebugToolbar;
use CodeIgniter\Filters\Honeypot;

class Filters extends BaseConfig
{
    /**
     * @var array<string, class-string|list<class-string>>
     */
    public array $aliases = [
        'csrf'            => CSRF::class,
        'toolbar'         => DebugToolbar::class,
        'honeypot'        => Honeypot::class,
        'auth'            => AuthFilter::class,   // ← 추가
        'redirect'        => RedirectFilter::class,
        'visitLog'        => VisitLogFilter::class,
        'blockedIp'       => BlockedIpFilter::class,
        'locale'          => LocaleFilter::class,
        'entitlement'     => EntitlementFilter::class,
        'staleSession'    => StaleSessionFilter::class,
        'securityHeaders' => SecurityHeadersFilter::class,
        'demo_guard'      => DemoGuardFilter::class,
    ];

    /**
     * @var array<string, mixed>
     */
    public array $globals = [
        'before' => [
            'locale',
            'redirect',
            'staleSession',
            'csrf'     => ['except' => ['api/*', 'board/image-upload', 'admin/media/upload']],
            'visitLog' => ['except' => VisitLogFilter::EXCLUDED_PATHS],
        ],
        'after' => ['toolbar'],
    ];

    /**
     * 차단 IP 검사는 라우트에 매칭되지 않는 주소(스캐너의 /foo/bar.php 등)에도 적용돼야 하므로
     * 라우트와 무관하게 항상 실행되는 required 필터에 둔다.
     *
     * @var array{before: list<string>, after: list<string>}
     */
    public array $required = [
        'before' => [
            'securityHeaders',
            'blockedIp',
        ],
        'after' => ['securityHeaders'],
    ];

    /**
     * @var array<string, list<string>>
     */
    public array $methods = [];

    /**
     * @var array<string, array<string, list<string>>>
     */
    public array $filters = [
        // 데모 모드에서 화면까지 막는 경로
        'demo_guard' => ['before' => [
            'auth/register', 'auth/social/*',
            'admin/backup', 'admin/backup/*',
            'admin/settings/theme', 'admin/settings/theme/*', 'admin/settings/oauth',
            'admin/subscribers/export',
            'admin/inquiries/export',
        ]],
        // 데모 모드에서 화면은 열고 저장만 막는 경로
        'demo_guard:write' => ['before' => [
            'admin/settings', 'admin/settings/*', 'admin/security', 'admin/security/*',
            'admin/users/*', 'admin/plugins/*', 'admin/subscribers/*',
            'admin/stats/*', 'admin/blocked-ips/*', 'admin/redirects', 'admin/redirects/*',
            // 문의 항목은 첨부파일 칸을, 광고는 임의 스크립트를 넣을 수 있다
            'admin/inquiry-fields', 'admin/inquiry-fields/*', 'admin/ads', 'admin/ads/*',
            'auth/profile', 'auth/withdraw', 'my/plugins/*',
            'board/ai-suggest', 'board/series-suggest', 'newsletter/subscribe', 'inquiry/submit',
        ]],
    ];
}
