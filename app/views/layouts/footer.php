<?php
/**
 * 文件路径: app/views/layouts/footer.php (新建)
 * 描述: 网站的通用页脚和脚本加载部分。
 */

// -------------------------------------------------------------------------
// 注意：此文件是一个布局组件，它期望以下变量已经被定义：
// $page_specific_scripts (页面专属JS文件数组)
// 以及在 config/app.php 中定义的常量 (COPYRIGHT_TEXT, APP_BASE_URL)
// -------------------------------------------------------------------------
?>
                </div> <?php // .content-container 结束 ?>
            </main> <?php // .content-area 结束 ?>

            <footer class="footer">
                &copy; <?php echo date('Y'); ?> <?php echo htmlspecialchars(defined('COPYRIGHT_TEXT') ? COPYRIGHT_TEXT : ''); ?>
            </footer>
        </div> <?php // .main-content-wrapper 结束 ?>
    </div> <?php // .page-wrapper 结束 ?>

    <?php // Toast通知的HTML容器，所有Toast消息都将在此显示 ?>
    <div id="toast-container"></div>

    <?php // 核心JS文件，并附加文件修改时间以防止浏览器缓存 ?>
    <script src="<?php echo APP_BASE_URL; ?>assets/js/format_utils.js?v=<?php echo filemtime(PROJECT_ROOT . '/public/assets/js/format_utils.js'); ?>"></script>
    <script src="<?php echo APP_BASE_URL; ?>assets/js/toast.js?v=<?php echo filemtime(PROJECT_ROOT . '/public/assets/js/toast.js'); ?>"></script>
    <script src="<?php echo APP_BASE_URL; ?>assets/js/main_layout.js?v=<?php echo filemtime(PROJECT_ROOT . '/public/assets/js/main_layout.js'); ?>"></script>

    <?php // 动态加载页面专属的JS ?>
    <?php foreach ($page_specific_scripts as $script): ?>
        <script src="<?php echo APP_BASE_URL . htmlspecialchars($script); ?>?v=<?php echo filemtime(PROJECT_ROOT . '/public/' . $script); ?>"></script>
    <?php endforeach; ?>

    <?php
    // --- Flash消息显示 ---
    // 调用助手函数，该函数会检查会话中是否有消息，
    // 如果有，则生成用于触发Toast通知的JavaScript脚本。
    display_flash_messages();
    ?>
</body>
</html>
