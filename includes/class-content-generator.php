<?php
/**
 * 内容生成器类
 * 
 * @package AI_Website_Content_Generator
 */

if (!defined('ABSPATH')) {
    exit;
}

class AIWCG_Content_Generator {
    
    private $claude_api;
    
    public function __construct() {
        $this->claude_api = new AIWCG_Claude_API();
    }
    
    public function generate_website_content($requirements) {
        // 创建备份（如果启用）
        $settings = get_option('aiwcg_settings', array());
        if (isset($settings['backup_before_update']) && $settings['backup_before_update']) {
            $this->create_backup();
        }
        
        // 调用Claude API生成内容
        $api_response = $this->claude_api->generate_website_content($requirements);
        
        if ($api_response['error']) {
            return false;
        }
        
        // 解析JSON响应
        $content_data = $this->parse_generated_content($api_response['message']);
        
        if (!$content_data) {
            return false;
        }
        
        // 更新网站内容
        $this->update_site_info($content_data['site_info']);
        $this->update_pages($content_data['pages']);
        $this->update_menu($content_data['menu_items']);
        
        return true;
    }
    
    private function parse_generated_content($response_text) {
        // 尝试提取JSON内容
        $json_start = strpos($response_text, '{');
        $json_end = strrpos($response_text, '}');
        
        if ($json_start === false || $json_end === false) {
            // 如果没有找到JSON，尝试使用正则表达式
            return $this->parse_structured_text($response_text);
        }
        
        $json_content = substr($response_text, $json_start, $json_end - $json_start + 1);
        $decoded = json_decode($json_content, true);
        
        if (json_last_error() === JSON_ERROR_NONE && $decoded) {
            return $decoded;
        }
        
        // JSON解析失败，尝试结构化文本解析
        return $this->parse_structured_text($response_text);
    }
    
    private function parse_structured_text($text) {
        // 基本的文本解析逻辑
        $result = array(
            'site_info' => array(),
            'pages' => array(),
            'menu_items' => array()
        );
        
        // 提取网站基本信息
        if (preg_match('/网站标题[：:]\s*(.+)/m', $text, $matches)) {
            $result['site_info']['title'] = trim($matches[1]);
        }
        
        if (preg_match('/网站描述[：:]\s*(.+)/m', $text, $matches)) {
            $result['site_info']['description'] = trim($matches[1]);
        }
        
        // 生成基本页面结构
        $default_pages = array(
            array(
                'title' => '首页',
                'slug' => 'home',
                'content' => $this->extract_page_content($text, '首页'),
                'meta_title' => $result['site_info']['title'] ?? '首页',
                'meta_description' => $result['site_info']['description'] ?? ''
            ),
            array(
                'title' => '关于我们',
                'slug' => 'about',
                'content' => $this->extract_page_content($text, '关于'),
                'meta_title' => '关于我们',
                'meta_description' => '了解我们的故事和团队'
            ),
            array(
                'title' => '服务',
                'slug' => 'services',
                'content' => $this->extract_page_content($text, '服务'),
                'meta_title' => '我们的服务',
                'meta_description' => '查看我们提供的专业服务'
            ),
            array(
                'title' => '联系我们',
                'slug' => 'contact',
                'content' => $this->extract_page_content($text, '联系'),
                'meta_title' => '联系我们',
                'meta_description' => '联系我们获取更多信息'
            )
        );
        
        $result['pages'] = $default_pages;
        
        // 生成菜单项
        $result['menu_items'] = array(
            array('title' => '首页', 'url' => home_url('/'), 'order' => 1),
            array('title' => '关于我们', 'url' => home_url('/about/'), 'order' => 2),
            array('title' => '服务', 'url' => home_url('/services/'), 'order' => 3),
            array('title' => '联系我们', 'url' => home_url('/contact/'), 'order' => 4)
        );
        
        return $result;
    }
    
    private function extract_page_content($text, $page_type) {
        // 简单的内容提取逻辑
        $content = "<h1>欢迎来到{$page_type}页面</h1>";
        $content .= "<p>这是由AI自动生成的{$page_type}内容。</p>";
        
        // 尝试从生成的文本中提取相关内容
        $lines = explode("\n", $text);
        $relevant_content = '';
        $in_section = false;
        
        foreach ($lines as $line) {
            if (stripos($line, $page_type) !== false) {
                $in_section = true;
                continue;
            }
            
            if ($in_section && (empty(trim($line)) || preg_match('/^[一二三四五六七八九十\d]+[、.]/', $line))) {
                if (!empty(trim($line))) {
                    $relevant_content .= "<p>" . trim($line) . "</p>";
                }
            }
        }
        
        if (!empty($relevant_content)) {
            $content .= $relevant_content;
        } else {
            $content .= "<p>正在准备{$page_type}的详细信息，敬请期待。</p>";
        }
        
        return $content;
    }
    
    private function update_site_info($site_info) {
        if (!empty($site_info['title'])) {
            update_option('blogname', $site_info['title']);
        }
        
        if (!empty($site_info['tagline'])) {
            update_option('blogdescription', $site_info['tagline']);
        }
        
        if (!empty($site_info['description'])) {
            update_option('blogdescription', $site_info['description']);
        }
        
        // 更新SEO设置（如果有SEO插件）
        $this->update_seo_settings($site_info);
    }
    
    private function update_pages($pages) {
        foreach ($pages as $page_data) {
            $existing_page = get_page_by_path($page_data['slug']);
            
            $page_args = array(
                'post_title' => $page_data['title'],
                'post_content' => $page_data['content'],
                'post_status' => 'publish',
                'post_type' => 'page',
                'post_name' => $page_data['slug']
            );
            
            if ($existing_page) {
                $page_args['ID'] = $existing_page->ID;
                wp_update_post($page_args);
                $page_id = $existing_page->ID;
            } else {
                $page_id = wp_insert_post($page_args);
            }
            
            if ($page_id && !is_wp_error($page_id)) {
                // 更新SEO元信息
                if (!empty($page_data['meta_title'])) {
                    update_post_meta($page_id, '_yoast_wpseo_title', $page_data['meta_title']);
                }
                
                if (!empty($page_data['meta_description'])) {
                    update_post_meta($page_id, '_yoast_wpseo_metadesc', $page_data['meta_description']);
                }
                
                // 如果是首页，设置为前端页面
                if ($page_data['slug'] === 'home') {
                    update_option('show_on_front', 'page');
                    update_option('page_on_front', $page_id);
                }
            }
        }
    }
    
    private function update_menu($menu_items) {
        // 获取或创建主菜单
        $menu_name = 'AI Generated Menu';
        $menu = wp_get_nav_menu_object($menu_name);
        
        if (!$menu) {
            $menu_id = wp_create_nav_menu($menu_name);
        } else {
            $menu_id = $menu->term_id;
            // 清空现有菜单项
            wp_delete_nav_menu($menu_id);
            $menu_id = wp_create_nav_menu($menu_name);
        }
        
        if (is_wp_error($menu_id)) {
            return;
        }
        
        foreach ($menu_items as $item) {
            wp_update_nav_menu_item($menu_id, 0, array(
                'menu-item-title' => $item['title'],
                'menu-item-url' => $item['url'],
                'menu-item-status' => 'publish',
                'menu-item-position' => $item['order']
            ));
        }
        
        // 设置为主菜单（如果主题支持）
        $locations = get_theme_mod('nav_menu_locations');
        $locations['primary'] = $menu_id;
        set_theme_mod('nav_menu_locations', $locations);
    }
    
    private function update_seo_settings($site_info) {
        // 支持Yoast SEO
        if (class_exists('WPSEO_Options')) {
            $yoast_options = get_option('wpseo');
            if ($yoast_options) {
                if (!empty($site_info['title'])) {
                    $yoast_options['title-home-wpseo'] = $site_info['title'];
                }
                if (!empty($site_info['description'])) {
                    $yoast_options['metadesc-home-wpseo'] = $site_info['description'];
                }
                update_option('wpseo', $yoast_options);
            }
        }
        
        // 支持All in One SEO
        if (class_exists('All_in_One_SEO_Pack')) {
            if (!empty($site_info['title'])) {
                update_option('aiosp_home_title', $site_info['title']);
            }
            if (!empty($site_info['description'])) {
                update_option('aiosp_home_description', $site_info['description']);
            }
        }
    }
    
    private function create_backup() {
        $backup_data = array(
            'timestamp' => current_time('mysql'),
            'site_title' => get_option('blogname'),
            'site_tagline' => get_option('blogdescription'),
            'pages' => array(),
            'menus' => array()
        );
        
        // 备份现有页面
        $pages = get_pages();
        foreach ($pages as $page) {
            $backup_data['pages'][] = array(
                'ID' => $page->ID,
                'title' => $page->post_title,
                'content' => $page->post_content,
                'slug' => $page->post_name
            );
        }
        
        // 备份菜单
        $menus = wp_get_nav_menus();
        foreach ($menus as $menu) {
            $menu_items = wp_get_nav_menu_items($menu->term_id);
            $backup_data['menus'][] = array(
                'id' => $menu->term_id,
                'name' => $menu->name,
                'items' => $menu_items
            );
        }
        
        // 保存备份
        $backup_key = 'aiwcg_backup_' . time();
        update_option($backup_key, $backup_data);
        
        // 清理旧备份（保留最近5个）
        $this->cleanup_old_backups();
    }
    
    private function cleanup_old_backups() {
        global $wpdb;
        
        $backups = $wpdb->get_results(
            "SELECT option_name FROM {$wpdb->options} 
             WHERE option_name LIKE 'aiwcg_backup_%' 
             ORDER BY option_id DESC LIMIT 10 OFFSET 5"
        );
        
        foreach ($backups as $backup) {
            delete_option($backup->option_name);
        }
    }
    
    public function restore_backup($backup_key) {
        $backup_data = get_option($backup_key);
        
        if (!$backup_data) {
            return false;
        }
        
        // 恢复网站基本信息
        update_option('blogname', $backup_data['site_title']);
        update_option('blogdescription', $backup_data['site_tagline']);
        
        // 恢复页面
        foreach ($backup_data['pages'] as $page_data) {
            wp_update_post(array(
                'ID' => $page_data['ID'],
                'post_title' => $page_data['title'],
                'post_content' => $page_data['content']
            ));
        }
        
        return true;
    }
    
    public function get_available_backups() {
        global $wpdb;
        
        $results = $wpdb->get_results(
            "SELECT option_name, option_value FROM {$wpdb->options} 
             WHERE option_name LIKE 'aiwcg_backup_%' 
             ORDER BY option_id DESC"
        );
        
        $backups = array();
        foreach ($results as $result) {
            $backup_data = maybe_unserialize($result->option_value);
            if ($backup_data && isset($backup_data['timestamp'])) {
                $backups[] = array(
                    'key' => $result->option_name,
                    'timestamp' => $backup_data['timestamp'],
                    'formatted_date' => date('Y-m-d H:i:s', strtotime($backup_data['timestamp']))
                );
            }
        }
        
        return $backups;
    }
}