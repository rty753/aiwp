<?php
/**
 * 管理页面类 - 专门为Astra主题和Starter Templates设计
 * 
 * @package Astra_Template_Replacer
 */

if (!defined('ABSPATH')) {
    exit;
}

class ATR_Admin_Page {
    
    public function __construct() {
        add_action('admin_menu', array($this, 'add_admin_menu'));
        add_action('admin_init', array($this, 'init_settings'));
        add_action('admin_enqueue_scripts', array($this, 'enqueue_scripts'));
    }
    
    public function add_admin_menu() {
        add_menu_page(
            'Astra Template Replacer',
            'Template Replacer',
            'manage_options',
            'astra-template-replacer',
            array($this, 'admin_page'),
            'dashicons-edit',
            30
        );
        
        add_submenu_page(
            'astra-template-replacer',
            'Settings',
            'Settings',
            'manage_options',
            'atr-settings',
            array($this, 'settings_page')
        );
    }
    
    public function init_settings() {
        register_setting('atr_settings_group', 'atr_claude_api_key');
        register_setting('atr_settings_group', 'atr_settings');
        
        add_settings_section(
            'atr_api_section',
            'Claude API 设置',
            null,
            'atr_settings'
        );
        
        add_settings_field(
            'atr_claude_api_key',
            'Claude API Key',
            array($this, 'api_key_field'),
            'atr_settings',
            'atr_api_section'
        );
        
        add_settings_section(
            'atr_general_section',
            '替换设置',
            null,
            'atr_settings'
        );
        
        add_settings_field(
            'atr_auto_detect_template',
            '自动检测模板类型',
            array($this, 'auto_detect_template_field'),
            'atr_settings',
            'atr_general_section'
        );
    }
    
    public function api_key_field() {
        $api_key = get_option('atr_claude_api_key', '');
        echo '<input type="password" id="atr_claude_api_key" name="atr_claude_api_key" value="' . esc_attr($api_key) . '" class="regular-text" />';
        echo '<p class="description">请输入您的Claude API密钥</p>';
    }
    
    public function auto_detect_template_field() {
        $settings = get_option('atr_settings', array());
        $checked = isset($settings['auto_detect_template']) ? $settings['auto_detect_template'] : true;
        echo '<input type="checkbox" id="atr_auto_detect_template" name="atr_settings[auto_detect_template]" value="1" ' . checked(1, $checked, false) . ' />';
        echo '<label for="atr_auto_detect_template">自动检测使用的Starter Template模板</label>';
    }
    
    public function enqueue_scripts($hook) {
        if (strpos($hook, 'astra-template-replacer') === false) {
            return;
        }
        
        wp_enqueue_script('atr-admin-js', ATR_PLUGIN_URL . 'assets/admin.js', array('jquery'), ATR_VERSION, true);
        wp_enqueue_style('atr-admin-css', ATR_PLUGIN_URL . 'assets/admin.css', array(), ATR_VERSION);
        
        wp_localize_script('atr-admin-js', 'atr_ajax', array(
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('atr_nonce'),
            'strings' => array(
                'processing' => '正在处理...',
                'error' => '发生错误',
                'success' => '操作成功',
                'preview' => '预览更改',
                'replace' => '确认替换'
            )
        ));
    }
    
    public function admin_page() {
        $detector = new ATR_Template_Detector();
        $template_info = $detector->get_current_template_info();
        ?>
        <div class="wrap">
            <h1>Astra Template Content Replacer</h1>
            <p class="description">专门为Astra主题和Starter Templates设计的智能内容替换工具</p>
            
            <?php if ($template_info['detected']): ?>
                <div class="atr-template-info">
                    <h2>检测到的模板信息</h2>
                    <div class="atr-info-card">
                        <p><strong>模板类型:</strong> <?php echo esc_html($template_info['template_name']); ?></p>
                        <p><strong>检测到的页面:</strong> <?php echo esc_html(implode(', ', $template_info['pages'])); ?></p>
                        <p><strong>可替换内容:</strong> <?php echo esc_html($template_info['replaceable_count']); ?> 个项目</p>
                    </div>
                </div>
            <?php else: ?>
                <div class="notice notice-warning">
                    <p>未检测到Starter Templates模板。请确保您已经安装了Starter Templates模板。</p>
                </div>
            <?php endif; ?>
            
            <div class="atr-main-form">
                <h2>公司/品牌信息</h2>
                <p class="description">请填写您的公司或品牌信息，AI会根据这些信息智能替换模板中的内容。</p>
                
                <form id="atr-company-form">
                    <table class="form-table">
                        <tr>
                            <th scope="row">
                                <label for="company_title">公司/网站标题</label>
                            </th>
                            <td>
                                <input type="text" id="company_title" name="company_title" class="regular-text" 
                                       placeholder="例如: 创新科技有限公司" required />
                                <p class="description">将替换模板中的网站标题和主标题</p>
                            </td>
                        </tr>
                        
                        <tr>
                            <th scope="row">
                                <label for="brand_name">品牌名称</label>
                            </th>
                            <td>
                                <input type="text" id="brand_name" name="brand_name" class="regular-text" 
                                       placeholder="例如: InnoTech" required />
                                <p class="description">品牌简称，用于导航和LOGO位置</p>
                            </td>
                        </tr>
                        
                        <tr>
                            <th scope="row">
                                <label for="company_description">公司简介</label>
                            </th>
                            <td>
                                <textarea id="company_description" name="company_description" rows="4" cols="50" 
                                         placeholder="描述您的公司业务、特色和优势..." required></textarea>
                                <p class="description">将用于生成关于我们页面和首页介绍内容</p>
                            </td>
                        </tr>
                        
                        <tr>
                            <th scope="row">
                                <label for="contact_info">联系信息</label>
                            </th>
                            <td>
                                <textarea id="contact_info" name="contact_info" rows="3" cols="50" 
                                         placeholder="电话: 400-xxx-xxxx&#10;邮箱: info@company.com&#10;地址: 北京市朝阳区..." required></textarea>
                                <p class="description">联系方式信息，将替换联系页面内容</p>
                            </td>
                        </tr>
                    </table>
                    
                    <div class="atr-actions">
                        <button type="button" id="atr-preview-btn" class="button button-secondary">
                            <span class="dashicons dashicons-visibility"></span>
                            预览更改
                        </button>
                        
                        <button type="button" id="atr-replace-btn" class="button button-primary" disabled>
                            <span class="dashicons dashicons-update"></span>
                            一键替换内容
                        </button>
                    </div>
                </form>
            </div>
            
            <!-- 预览区域 -->
            <div id="atr-preview-section" class="atr-preview-section" style="display: none;">
                <h2>预览更改</h2>
                <div id="atr-preview-content"></div>
            </div>
            
            <!-- 进度指示器 -->
            <div id="atr-progress" class="atr-progress" style="display: none;">
                <div class="atr-progress-bar">
                    <div class="atr-progress-fill"></div>
                </div>
                <p class="atr-progress-text">正在处理...</p>
            </div>
        </div>
        <?php
    }
    
    public function settings_page() {
        ?>
        <div class="wrap">
            <h1>Astra Template Replacer - 设置</h1>
            
            <form method="post" action="options.php">
                <?php
                settings_fields('atr_settings_group');
                do_settings_sections('atr_settings');
                submit_button();
                ?>
            </form>
            
            <div class="atr-api-test" style="margin-top: 30px; padding: 20px; background: #f9f9f9; border: 1px solid #ddd; border-radius: 8px;">
                <h3>API连接测试</h3>
                <p>点击下方按钮测试Claude API连接状态</p>
                <button type="button" id="atr-test-api" class="button button-secondary">测试API连接</button>
                <div id="atr-api-test-result" style="margin-top: 15px;"></div>
            </div>
            
            <script>
            jQuery(document).ready(function($) {
                $('#atr-test-api').on('click', function() {
                    var $button = $(this);
                    var $result = $('#atr-api-test-result');
                    
                    $button.prop('disabled', true).text('测试中...');
                    $result.html('<p>正在测试API连接...</p>');
                    
                    $.ajax({
                        url: ajaxurl,
                        type: 'POST',
                        data: {
                            action: 'atr_test_api',
                            nonce: '<?php echo wp_create_nonce('atr_test_api_nonce'); ?>'
                        },
                        success: function(response) {
                            if (response.success) {
                                $result.html('<div style="color: green; padding: 10px; background: #d4edda; border: 1px solid #c3e6cb; border-radius: 4px;"><strong>✓ API连接成功</strong><br>' + response.data.message + '</div>');
                            } else {
                                $result.html('<div style="color: red; padding: 10px; background: #f8d7da; border: 1px solid #f5c6cb; border-radius: 4px;"><strong>✗ API连接失败</strong><br>' + (response.data.message || '未知错误') + '</div>');
                            }
                        },
                        error: function(xhr, status, error) {
                            $result.html('<div style="color: red; padding: 10px; background: #f8d7da; border: 1px solid #f5c6cb; border-radius: 4px;"><strong>✗ 网络错误</strong><br>状态: ' + status + '<br>错误: ' + error + '<br>响应: ' + xhr.responseText + '</div>');
                        },
                        complete: function() {
                            $button.prop('disabled', false).text('测试API连接');
                        }
                    });
                });
            });
            </script>
            
            <div class="atr-settings-info">
                <h3>使用说明</h3>
                <ol>
                    <li>确保您正在使用Astra主题</li>
                    <li>通过Starter Templates插件导入预制模板</li>
                    <li>在设置中配置Claude API密钥</li>
                    <li>在主页面填写您的公司信息</li>
                    <li>预览更改后点击"一键替换内容"</li>
                </ol>
                
                <h3>支持的模板类型</h3>
                <ul>
                    <li>商业/企业类模板</li>
                    <li>创意/设计类模板</li>
                    <li>科技/软件类模板</li>
                    <li>餐厅/食品类模板</li>
                    <li>健身/运动类模板</li>
                    <li>更多类型持续添加中...</li>
                </ul>
                
                <h3>系统要求</h3>
                <ul>
                    <li>WordPress 6.2 或更高版本</li>
                    <li>PHP 8.1 或更高版本</li>
                    <li>Astra主题（免费或专业版）</li>
                    <li>Starter Templates插件</li>
                    <li>有效的Claude API密钥</li>
                </ul>
            </div>
        </div>
        <?php
    }
}