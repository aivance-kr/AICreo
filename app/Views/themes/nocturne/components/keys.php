<?php
/**
 * 건반 바 스트립 — 제호 가장자리 한 곳에만 쓰는 장식. 흰 건반 14개 위에 검은 건반 10개.
 */
$blackKeys = [4.4, 11.6, 25.9, 33.0, 40.2, 54.4, 61.6, 75.9, 83.0, 90.2];
?>
<div class="nc-keys" aria-hidden="true">
    <div class="nc-keys__frame">
        <div class="nc-keys__white"><?= str_repeat('<i></i>', 14) ?></div>
        <div class="nc-keys__black">
            <?php foreach ($blackKeys as $left): ?><i style="left:<?= $left ?>%"></i><?php endforeach; ?>
        </div>
    </div>
</div>
