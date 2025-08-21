<?php
/**
 * Plugin Name: Astra Template Content Replacer
 * Plugin URI: https://example.com
 * Description: 专门为Astra主题和Starter Templates设计的智能内容替换工具，通过Claude API自动改写模板内容
 * Version: 2.0.0
 * Author: Your Name
 * Text Domain: astra-template-replacer
 * Requires at least: 6.2
 * Tested up to: 6.3
 * Requires PHP: 8.1
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 */

// 防止直接访问
if (!defined('ABSPATH')) {
    exit;
}

// 定义插件常量
define('ATR_PLUGIN_URL', plugin_dir_url(__FILE__));
define('ATR_PLUGIN_PATH', plugin_dir_path(__FILE__));
define('ATR_VERSION', '2.0.0');

class Astra_Template_Replacer {
    
    private static $instance = null;
    
    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    private function __construct() {
        add_action('init', array($this, 'init'));
        register_activation_hook(__FILE__, array($this, 'activate'));
        register_deactivation_hook(__FILE__, array($this, 'deactivate'));
        register_uninstall_hook(__FILE__, array('Astra_Template_Replacer', 'uninstall'));
    }
    
    public function init() {
        // 检查主题兼容性
        if (!$this->is_astra_theme()) {
            add_action('admin_notices', array($this, 'theme_compatibility_notice'));
            return;
        }
        
        // 加载文本域
        load_plugin_textdomain('astra-template-replacer', false, dirname(plugin_basename(__FILE__)) . '/languages');
        
        // 加载核心文件
        $this->load_dependencies();
        
        // 初始化管理页面
        if (is_admin()) {
            new ATR_Admin_Page();
        }
        
        // 添加AJAX处理
        add_action('wp_ajax_atr_replace_content', array($this, 'handle_replace_content_ajax'));
        add_action('wp_ajax_atr_preview_changes', array($this, 'handle_preview_changes_ajax'));
        add_action('wp_ajax_atr_test_api', array($this, 'handle_test_api_ajax'));
    }
    
    private function load_dependencies() {
        require_once ATR_PLUGIN_PATH . 'includes/class-admin-page.php';
        require_once ATR_PLUGIN_PATH . 'includes/class-claude-api.php';
        require_once ATR_PLUGIN_PATH . 'includes/class-content-replacer-v3.php';
        require_once ATR_PLUGIN_PATH . 'includes/class-template-detector.php';
    }
    
    private function is_astra_theme() {
        $theme = wp_get_theme();
        return $theme->get('Name') === 'Astra' || $theme->get('Template') === 'astra';
    }
    
    public function theme_compatibility_notice() {
        echo '<div class="notice notice-error"><p><strong>Astra Template Replacer:</strong> 此插件需要Astra主题才能正常工作。请安装并启用Astra主题。</p></div>';
    }
    
    public function handle_replace_content_ajax() {
        try {
            check_ajax_referer('atr_nonce', 'nonce');
            
            if (!current_user_can('manage_options')) {
                wp_send_json_error(array('message' => '权限不足'));
                return;
            }
            
            $company_info = array(
                'title' => sanitize_text_field($_POST['company_title'] ?? ''),
                'description' => sanitize_textarea_field($_POST['company_description'] ?? ''),
                'contact' => sanitize_textarea_field($_POST['contact_info'] ?? ''),
                'brand' => sanitize_text_field($_POST['brand_name'] ?? '')
            );
            
            // 验证必需字段
            if (empty($company_info['title']) || empty($company_info['brand'])) {
                wp_send_json_error(array('message' => '公司标题和品牌名称不能为空'));
                return;
            }
            
            $replacer = new ATR_Content_Replacer_V3();
            $result = $replacer->replace_template_content($company_info);
            
            if ($result['success']) {
                wp_send_json_success(array('message' => $result['message']));
            } else {
                wp_send_json_error(array('message' => $result['message']));
            }
            
        } catch (Exception $e) {
            error_log('ATR Replace Content Error: ' . $e->getMessage());
            wp_send_json_error(array('message' => 'PHP错误: ' . $e->getMessage()));
        }
    }
    
    public function handle_preview_changes_ajax() {
        try {
            check_ajax_referer('atr_nonce', 'nonce');
            
            if (!current_user_can('manage_options')) {
                wp_send_json_error(array('message' => '权限不足'));
                return;
            }
            
            $company_info = array(
                'title' => sanitize_text_field($_POST['company_title'] ?? ''),
                'description' => sanitize_textarea_field($_POST['company_description'] ?? ''),
                'contact' => sanitize_textarea_field($_POST['contact_info'] ?? ''),
                'brand' => sanitize_text_field($_POST['brand_name'] ?? '')
            );
            
            // 验证必需字段
            if (empty($company_info['title']) || empty($company_info['brand'])) {
                wp_send_json_error(array('message' => '公司标题和品牌名称不能为空'));
                return;
            }
            
            $replacer = new ATR_Content_Replacer_V3();
            $result = $replacer->preview_content_changes($company_info);
            
            if (isset($result['error'])) {
                wp_send_json_error(array('message' => $result['error']));
            } else {
                wp_send_json_success($result);
            }
            
        } catch (Exception $e) {
            error_log('ATR Preview Error: ' . $e->getMessage());
            wp_send_json_error(array('message' => 'PHP错误: ' . $e->getMessage()));
        }
    }
    
    public function handle_test_api_ajax() {
        try {
            check_ajax_referer('atr_test_api_nonce', 'nonce');
            
            if (!current_user_can('manage_options')) {
                wp_send_json_error(array('message' => '权限不足'));
                return;
            }
            
            $api_key = get_option('atr_claude_api_key', '');
            if (empty($api_key)) {
                wp_send_json_error(array('message' => 'API密钥未设置'));
                return;
            }
            
            $claude_api = new ATR_Claude_API();
            $test_response = $claude_api->send_message('请回复"连接成功"以确认API连接正常。');
            
            if ($test_response['error']) {
                wp_send_json_error(array('message' => $test_response['message']));
            } else {
                wp_send_json_success(array('message' => 'API连接正常，Claude回复: ' . substr($test_response['message'], 0, 100) . '...'));
            }
            
        } catch (Exception $e) {
            wp_send_json_error(array('message' => 'PHP错误: ' . $e->getMessage()));
        }
    }
    
    public function activate() {
        // 创建必要的数据库表或选项
        add_option('atr_claude_api_key', '');
        add_option('atr_settings', array(
            'backup_before_replace' => true,
            'auto_detect_template' => true,
            'replace_images' => false
        ));
    }
    
    public function deactivate() {
        // 清理临时数据
    }
    
    public static function uninstall() {
        // 删除选项
        delete_option('atr_claude_api_key');
        delete_option('atr_settings');
        
        // 清理备份数据
        global $wpdb;
        $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE 'atr_backup_%'");
    }
}

// 初始化插件
Astra_Template_Replacer::get_instance();