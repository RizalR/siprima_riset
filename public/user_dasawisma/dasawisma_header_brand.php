<?php

if (!function_exists('render_dasawisma_header_brand')) {
    function render_dasawisma_header_brand(string $title, ?string $subtitle = null): void
    {
        $safeTitle = htmlspecialchars($title, ENT_QUOTES, 'UTF-8');
        $safeSubtitle = $subtitle !== null
            ? htmlspecialchars($subtitle, ENT_QUOTES, 'UTF-8')
            : null;
        ?>
        <div class="left-header user-header-brand">
            <img
                class="user-header-brand__logo"
                src="../assets/logo sip pkk.png"
                alt=""
                width="32"
                height="32"
                aria-hidden="true"
            >
            <div class="user-header-brand__copy">
                <div class="title"><?= $safeTitle ?></div>
                <?php if ($safeSubtitle !== null && $safeSubtitle !== ''): ?>
                    <div class="subtitle"><?= $safeSubtitle ?></div>
                <?php endif; ?>
            </div>
        </div>
        <?php
    }
}
