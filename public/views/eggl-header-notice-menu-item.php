<?php if (!defined('ABSPATH')) exit;
/**
 * Nav-menu-item placement: appended to a theme_location's menu output so the
 * notice sits inline with items like Home / Cart / Checkout. The modal is
 * rendered separately, once, in the footer (EGGL_Frontend::render_header_notice_modal()).
 * @var string $eggl_notice_src
 * @var string $eggl_notice_alt
 * @var string $eggl_header_text
 * @var string $eggl_modal_id
 */
?>
<li class="menu-item eggl-header-notice-menu-item">
  <?php include EGGL_PATH . 'public/views/eggl-header-notice-trigger.php'; ?>
</li>
