<?php

declare(strict_types=1);

namespace App\Commands;

use App\Libraries\AimagoStaging;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Config\Aimago;

/**
 * aimago 스테이징 디렉터리에서 오래된 업로드 원본을 지운다. 하루 한 번 이상 크론으로 실행한다.
 */
class AimagoCleanStagingCommand extends BaseCommand
{
    protected $group       = 'Blog';
    protected $name        = 'aimago:clean-staging';
    protected $description = 'aimago 스테이징에 남은 오래된 업로드 원본을 지웁니다.';
    protected $usage       = 'aimago:clean-staging [--hours 24]';
    protected $options     = ['--hours' => '보관 시간 (기본 ' . AimagoStaging::RETENTION_HOURS . ')'];

    public function run(array $params)
    {
        $hours   = max(1, (int) (CLI::getOption('hours') ?? AimagoStaging::RETENTION_HOURS));
        $removed = AimagoStaging::purge(config(Aimago::class)->stagingPath, $hours);

        CLI::write(sprintf('완료: 스테이징 파일 %d개 삭제 (%d시간 경과).', $removed, $hours), 'green');
    }
}
