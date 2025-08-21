<?php
/**
 * 内容替换器类 - 智能替换Astra模板内容
 * 
 * @package Astra_Template_Replacer
 */

if (!defined('ABSPATH')) {
    exit;
}

class ATR_Content_Replacer {
    
    private $claude_api;
    private $template_detector;
    
    public function __construct() {
        $this->claude_api = new ATR_Claude_API();
        $this->template_detector = new ATR_Template_Detector();
    }
    
    public function replace_template_content($company_info) {
        // 创建备份
        $settings = get_option('atr_settings', array());
        if (isset($settings['backup_before_replace']) && $settings['backup_before_replace']) {
            $this->create_backup();
        }
        
        try {
            // 获取模板信息
            $template_info = $this->template_detector->get_current_template_info();
            
            if (!$template_info['detected']) {
                return false;
            }
            
            // 直接执行文本替换，不使用AI生成
            $replacement_data = array(
                'title' => $company_info['title'],
                'brand' => $company_info['brand'],
                'description' => $company_info['description'],
                'contact' => $company_info['contact']
            );
            
            // 更新网站基本信息
            $this->update_site_information($replacement_data);
            
            // 执行精确的内容替换
            $this->update_pages_content($replacement_data);
            
            // 更新菜单（如果需要的话）
            $this->update_menu_labels($replacement_data);
            
            return true;
            
        } catch (Exception $e) {
            error_log('ATR Content Replacement Error: ' . $e->getMessage());
            return false;
        }
    }
    
    public function preview_content_changes($company_info) {
        try {
            // 验证输入参数
            if (empty($company_info['title']) || empty($company_info['brand'])) {
                return array('error' => '公司标题和品牌名称不能为空');
            }
            
            $template_info = $this->template_detector->get_current_template_info();
            
            if (!$template_info['detected']) {
                return array('error' => '未检测到有效模板。请确保已安装Astra主题和Starter Templates，并导入了预制模板。');
            }
            
            // 准备替换数据
            $replacement_data = array(
                'title' => $company_info['title'],
                'brand' => $company_info['brand'],
                'description' => $company_info['description'],
                'contact' => $company_info['contact']
            );
            
            // 分析将要进行的替换
            $preview_data = $this->analyze_replacements($replacement_data);
            
            return array(
                'success' => true,
                'preview' => array(
                    'site_title' => $replacement_data['title'],
                    'site_tagline' => $replacement_data['description'],
                    'replacements' => $preview_data['replacements'],
                    'affected_pages' => $preview_data['affected_pages']
                ),
                'changes_count' => $preview_data['total_changes']
            );
            
        } catch (Exception $e) {
            error_log('ATR Preview Content Changes Error: ' . $e->getMessage());
            return array('error' => 'PHP错误: ' . $e->getMessage());
        }
    }
    
    private function analyze_replacements($replacement_data) {
        $replacements = array();
        $affected_pages = array();
        $total_changes = 0;
        
        // 获取所有页面
        $pages = get_pages();
        
        foreach ($pages as $page) {
            $page_changes = array();
            $content = $page->post_content;
            
            // 检查每个替换模式
            $placeholder_patterns = array(
                'Company Name' => $replacement_data['brand'],
                'Your Company' => $replacement_data['brand'],
                'Sample Company' => $replacement_data['brand'],
                'Business Name' => $replacement_data['title'],
                'Your Business' => $replacement_data['title'],
                'Lorem ipsum dolor sit amet' => $replacement_data['description'],
                'Sample text' => $replacement_data['description'],
                'Your content goes here' => $replacement_data['description'],
            );
            
            foreach ($placeholder_patterns as $pattern => $replacement) {
                if (!empty($replacement) && stripos($content, $pattern) !== false) {
                    $page_changes[] = array(
                        'from' => $pattern,
                        'to' => $replacement,
                        'type' => 'text_replacement'
                    );
                    $total_changes++;
                }
            }
            
            // 检查联系信息替换
            $contact_replacements = $this->analyze_contact_replacements($content, $replacement_data['contact']);
            $page_changes = array_merge($page_changes, $contact_replacements);
            $total_changes += count($contact_replacements);
            
            if (!empty($page_changes)) {
                $affected_pages[] = array(
                    'title' => $page->post_title,
                    'changes' => $page_changes
                );
            }
        }
        
        // 网站标题和描述也算作更改
        $total_changes += 2;
        
        return array(
            'replacements' => $placeholder_patterns,
            'affected_pages' => $affected_pages,
            'total_changes' => $total_changes
        );
    }
    
    private function analyze_contact_replacements($content, $contact_info) {
        $changes = array();
        
        // 检查电话号码
        $phone = $this->extract_phone($contact_info);
        if (!empty($phone) && preg_match('/\+1 \(555\) [0-9-]+/', $content)) {
            $changes[] = array(
                'from' => '样本电话号码',
                'to' => $phone,
                'type' => 'contact_phone'
            );
        }
        
        // 检查邮箱地址
        $email = $this->extract_email($contact_info);
        if (!empty($email) && (stripos($content, 'contact@example.com') !== false || stripos($content, 'info@yourcompany.com') !== false)) {
            $changes[] = array(
                'from' => '样本邮箱地址',
                'to' => $email,
                'type' => 'contact_email'
            );
        }
        
        // 检查地址信息
        $address = $this->extract_address($contact_info);
        if (!empty($address) && (stripos($content, '123 Main Street') !== false || stripos($content, 'Your Address Here') !== false)) {
            $changes[] = array(
                'from' => '样本地址',
                'to' => $address,
                'type' => 'contact_address'
            );
        }
        
        return $changes;
    }
    
    private function generate_content_with_claude($company_info, $template_info, $preview_only = false) {
        try {
            $prompt = $this->build_content_generation_prompt($company_info, $template_info);
            $response = $this->claude_api->generate_template_content($prompt, $preview_only);
            
            if ($response['error']) {
                error_log('Claude API Error: ' . $response['message']);
                return array('error' => 'Claude API错误: ' . $response['message']);
            }
            
            $parsed_content = $this->parse_generated_content($response['message'], $company_info);
            if (!$parsed_content) {
                return array('error' => '内容解析失败，API返回的数据格式不正确');
            }
            
            return $parsed_content;
            
        } catch (Exception $e) {
            error_log('Generate Content Error: ' . $e->getMessage());
            return array('error' => '生成内容时发生错误: ' . $e->getMessage());
        }
    }
    
    private function build_content_generation_prompt($company_info, $template_info) {
        $prompt = "我需要你帮我改写一个{$template_info['template_name']}的网站内容。\n\n";
        
        $prompt .= "公司信息：\n";
        $prompt .= "- 公司名称: {$company_info['title']}\n";
        $prompt .= "- 品牌名称: {$company_info['brand']}\n";
        $prompt .= "- 公司简介: {$company_info['description']}\n";
        $prompt .= "- 联系信息: {$company_info['contact']}\n\n";
        
        $prompt .= "请为以下页面生成专业的内容：\n";
        foreach ($template_info['pages'] as $page) {
            $prompt .= "- {$page}\n";
        }
        
        $prompt .= "\n请以JSON格式返回，包含以下结构：\n";
        $prompt .= "{\n";
        $prompt .= '  "site_title": "网站标题",';
        $prompt .= '  "site_tagline": "网站标语",';
        $prompt .= '  "pages": [';
        $prompt .= '    {';
        $prompt .= '      "slug": "页面别名",';
        $prompt .= '      "title": "页面标题",';
        $prompt .= '      "content": "页面内容HTML"';
        $prompt .= '    }';
        $prompt .= '  ],';
        $prompt .= '  "menu_items": [';
        $prompt .= '    {';
        $prompt .= '      "title": "菜单标题",';
        $prompt .= '      "slug": "对应页面别名"';
        $prompt .= '    }';
        $prompt .= '  ]';
        $prompt .= "}\n\n";
        
        $prompt .= "要求：\n";
        $prompt .= "1. 内容要专业、吸引人，符合{$template_info['template_type']}行业特点\n";
        $prompt .= "2. 保持原有的HTML结构和CSS类名\n";
        $prompt .= "3. 所有内容使用中文\n";
        $prompt .= "4. 包含适当的SEO关键词\n";
        $prompt .= "5. 联系信息要准确使用提供的信息\n";
        
        return $prompt;
    }
    
    private function parse_generated_content($response_text, $company_info) {
        // 尝试解析JSON
        $json_start = strpos($response_text, '{');
        $json_end = strrpos($response_text, '}');
        
        if ($json_start !== false && $json_end !== false) {
            $json_content = substr($response_text, $json_start, $json_end - $json_start + 1);
            $decoded = json_decode($json_content, true);
            
            if (json_last_error() === JSON_ERROR_NONE && $decoded) {
                return $this->validate_and_enhance_content($decoded, $company_info);
            }
        }
        
        // JSON解析失败，使用后备方案
        return $this->create_fallback_content($company_info, $response_text);
    }
    
    private function validate_and_enhance_content($content, $company_info) {
        // 确保必要字段存在
        if (!isset($content['site_title'])) {
            $content['site_title'] = $company_info['title'];
        }
        
        if (!isset($content['site_tagline'])) {
            $content['site_tagline'] = $company_info['description'];
        }
        
        // 验证和增强页面内容
        if (isset($content['pages'])) {
            foreach ($content['pages'] as &$page) {
                if (empty($page['content'])) {
                    $page['content'] = $this->generate_default_page_content($page['slug'], $company_info);
                }
                
                // 确保内容包含公司信息
                $page['content'] = $this->inject_company_info($page['content'], $company_info);
            }
        }
        
        // 验证菜单项
        if (!isset($content['menu_items']) || empty($content['menu_items'])) {
            $content['menu_items'] = $this->generate_default_menu_items();
        }
        
        return $content;
    }
    
    private function create_fallback_content($company_info, $response_text) {
        return array(
            'site_title' => $company_info['title'],
            'site_tagline' => substr($company_info['description'], 0, 100),
            'pages' => array(
                array(
                    'slug' => 'home',
                    'title' => '首页',
                    'content' => $this->generate_home_page_content($company_info, $response_text)
                ),
                array(
                    'slug' => 'about',
                    'title' => '关于我们',
                    'content' => $this->generate_about_page_content($company_info)
                ),
                array(
                    'slug' => 'contact',
                    'title' => '联系我们',
                    'content' => $this->generate_contact_page_content($company_info)
                )
            ),
            'menu_items' => $this->generate_default_menu_items()
        );
    }
    
    private function generate_default_page_content($slug, $company_info) {
        $content_templates = array(
            'home' => $this->generate_home_page_content($company_info),
            'about' => $this->generate_about_page_content($company_info),
            'services' => $this->generate_services_page_content($company_info),
            'contact' => $this->generate_contact_page_content($company_info)
        );
        
        return isset($content_templates[$slug]) ? $content_templates[$slug] : 
               "<h1>欢迎来到{$company_info['title']}</h1><p>{$company_info['description']}</p>";
    }
    
    private function generate_home_page_content($company_info, $ai_content = '') {
        $content = "<div class='home-hero'>";
        $content .= "<h1>欢迎来到{$company_info['title']}</h1>";
        $content .= "<p class='hero-subtitle'>{$company_info['description']}</p>";
        $content .= "</div>";
        
        if (!empty($ai_content)) {
            $content .= "<div class='home-content'>";
            $content .= "<p>" . strip_tags(substr($ai_content, 0, 500)) . "</p>";
            $content .= "</div>";
        }
        
        return $content;
    }
    
    private function generate_about_page_content($company_info) {
        $content = "<div class='about-section'>";
        $content .= "<h1>关于{$company_info['brand']}</h1>";
        $content .= "<div class='about-content'>";
        $content .= "<p>{$company_info['description']}</p>";
        $content .= "<p>我们致力于为客户提供优质的服务，凭借专业的团队和丰富的经验，{$company_info['brand']}已经成为行业内的知名品牌。</p>";
        $content .= "</div>";
        $content .= "</div>";
        
        return $content;
    }
    
    private function generate_services_page_content($company_info) {
        $content = "<div class='services-section'>";
        $content .= "<h1>我们的服务</h1>";
        $content .= "<div class='services-intro'>";
        $content .= "<p>{$company_info['brand']}提供专业的服务解决方案。</p>";
        $content .= "</div>";
        $content .= "</div>";
        
        return $content;
    }
    
    private function generate_contact_page_content($company_info) {
        $contact_lines = explode("\n", $company_info['contact']);
        
        $content = "<div class='contact-section'>";
        $content .= "<h1>联系我们</h1>";
        $content .= "<div class='contact-info'>";
        
        foreach ($contact_lines as $line) {
            if (!empty(trim($line))) {
                $content .= "<p>" . esc_html(trim($line)) . "</p>";
            }
        }
        
        $content .= "</div>";
        $content .= "</div>";
        
        return $content;
    }
    
    private function generate_default_menu_items() {
        return array(
            array('title' => '首页', 'slug' => 'home'),
            array('title' => '关于我们', 'slug' => 'about'),
            array('title' => '服务', 'slug' => 'services'),
            array('title' => '联系我们', 'slug' => 'contact')
        );
    }
    
    private function inject_company_info($content, $company_info) {
        // 替换常见占位符
        $replacements = array(
            'Company Name' => $company_info['brand'],
            'Your Company' => $company_info['brand'],
            'Sample Company' => $company_info['brand'],
            'Business Name' => $company_info['title'],
            'Lorem ipsum' => $company_info['description']
        );
        
        foreach ($replacements as $placeholder => $replacement) {
            $content = str_ireplace($placeholder, $replacement, $content);
        }
        
        return $content;
    }
    
    private function update_site_information($replacement_data) {
        // 更新网站标题和标语
        update_option('blogname', $replacement_data['title']);
        update_option('blogdescription', $replacement_data['description']);
    }
    
    private function update_pages_content($replacement_data) {
        // 获取所有页面
        $pages = get_pages();
        
        foreach ($pages as $page) {
            $content_updated = false;
            $original_content = $page->post_content;
            $updated_content = $original_content;
            
            // 执行精确的文本替换，保持HTML结构
            $updated_content = $this->replace_text_content($updated_content, $replacement_data);
            
            // 只有内容确实发生变化时才更新
            if ($updated_content !== $original_content) {
                wp_update_post(array(
                    'ID' => $page->ID,
                    'post_content' => $updated_content
                ));
                $content_updated = true;
            }
            
            // 处理Elementor页面数据（如果使用Elementor）
            $this->update_elementor_content($page->ID, $replacement_data);
            
            // 处理Gutenberg块数据
            $this->update_gutenberg_blocks($page->ID, $replacement_data);
        }
    }
    
    private function replace_text_content($content, $replacement_data) {
        // 常见的占位符文本模式
        $placeholder_patterns = array(
            // 公司名称相关
            '/Company Name/i' => $replacement_data['brand'],
            '/Your Company/i' => $replacement_data['brand'], 
            '/Sample Company/i' => $replacement_data['brand'],
            '/Business Name/i' => $replacement_data['title'],
            '/Your Business/i' => $replacement_data['title'],
            
            // Lorem ipsum和样本文本
            '/Lorem ipsum[^<]*?dolor sit amet[^<]*?/i' => $replacement_data['description'],
            '/This is a sample text[^<]*?\./i' => $replacement_data['description'],
            '/Sample text goes here[^<]*?\./i' => $replacement_data['description'],
            '/Your content goes here[^<]*?\./i' => $replacement_data['description'],
            
            // 联系信息占位符
            '/\+1 \(555\) [0-9-]+/' => $this->extract_phone($replacement_data['contact']),
            '/contact@example\.com/i' => $this->extract_email($replacement_data['contact']),
            '/info@yourcompany\.com/i' => $this->extract_email($replacement_data['contact']),
            
            // 地址信息
            '/123 Main Street, City, State 12345/' => $this->extract_address($replacement_data['contact']),
            '/Your Address Here/' => $this->extract_address($replacement_data['contact']),
        );
        
        // 执行替换
        foreach ($placeholder_patterns as $pattern => $replacement) {
            if (!empty($replacement)) {
                $content = preg_replace($pattern, $replacement, $content);
            }
        }
        
        return $content;
    }
    
    private function extract_phone($contact_info) {
        // 从联系信息中提取电话号码
        if (preg_match('/(?:电话|手机|tel|phone)[:：]\s*([0-9\s\-\+\(\)]+)/i', $contact_info, $matches)) {
            return trim($matches[1]);
        }
        return '';
    }
    
    private function extract_email($contact_info) {
        // 从联系信息中提取邮箱
        if (preg_match('/([a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,})/', $contact_info, $matches)) {
            return $matches[1];
        }
        return '';
    }
    
    private function extract_address($contact_info) {
        // 从联系信息中提取地址
        $lines = explode("\n", $contact_info);
        foreach ($lines as $line) {
            if (preg_match('/(?:地址|address)[:：]\s*(.+)/i', $line, $matches)) {
                return trim($matches[1]);
            }
        }
        return '';
    }
    
    private function update_elementor_content($page_id, $replacement_data) {
        // 检查是否使用了Elementor
        $elementor_data = get_post_meta($page_id, '_elementor_data', true);
        if (empty($elementor_data)) {
            return;
        }
        
        // 解析Elementor数据
        $elements = json_decode($elementor_data, true);
        if (!$elements) {
            return;
        }
        
        // 递归替换Elementor元素中的文本
        $updated_elements = $this->replace_elementor_elements($elements, $replacement_data);
        
        // 保存更新的Elementor数据
        if ($updated_elements !== $elements) {
            update_post_meta($page_id, '_elementor_data', wp_slash(wp_json_encode($updated_elements)));
        }
    }
    
    private function replace_elementor_elements($elements, $replacement_data) {
        foreach ($elements as &$element) {
            // 处理文本小工具
            if (isset($element['widgetType']) && in_array($element['widgetType'], ['text-editor', 'heading', 'button'])) {
                if (isset($element['settings']['editor'])) {
                    $element['settings']['editor'] = $this->replace_text_content($element['settings']['editor'], $replacement_data);
                }
                if (isset($element['settings']['title'])) {
                    $element['settings']['title'] = $this->replace_text_content($element['settings']['title'], $replacement_data);
                }
                if (isset($element['settings']['text'])) {
                    $element['settings']['text'] = $this->replace_text_content($element['settings']['text'], $replacement_data);
                }
            }
            
            // 递归处理子元素
            if (isset($element['elements']) && is_array($element['elements'])) {
                $element['elements'] = $this->replace_elementor_elements($element['elements'], $replacement_data);
            }
        }
        
        return $elements;
    }
    
    private function update_gutenberg_blocks($page_id, $replacement_data) {
        // 获取页面内容
        $post = get_post($page_id);
        if (!$post) {
            return;
        }
        
        // 检查是否使用了Gutenberg块
        if (!has_blocks($post->post_content)) {
            return;
        }
        
        // 解析块
        $blocks = parse_blocks($post->post_content);
        $updated_blocks = $this->replace_gutenberg_block_content($blocks, $replacement_data);
        
        // 重新序列化块
        $updated_content = serialize_blocks($updated_blocks);
        
        // 只在内容确实发生变化时更新
        if ($updated_content !== $post->post_content) {
            wp_update_post(array(
                'ID' => $page_id,
                'post_content' => $updated_content
            ));
        }
    }
    
    private function replace_gutenberg_block_content($blocks, $replacement_data) {
        foreach ($blocks as &$block) {
            // 处理文本内容
            if (!empty($block['innerHTML'])) {
                $block['innerHTML'] = $this->replace_text_content($block['innerHTML'], $replacement_data);
            }
            
            // 处理块属性中的文本
            if (!empty($block['attrs'])) {
                foreach ($block['attrs'] as $key => &$value) {
                    if (is_string($value)) {
                        $value = $this->replace_text_content($value, $replacement_data);
                    }
                }
            }
            
            // 递归处理内部块
            if (!empty($block['innerBlocks'])) {
                $block['innerBlocks'] = $this->replace_gutenberg_block_content($block['innerBlocks'], $replacement_data);
            }
        }
        
        return $blocks;
    }
    
    private function find_page_by_slug($slug) {
        return get_page_by_path($slug);
    }
    
    private function update_menu_labels($replacement_data) {
        // 获取所有菜单
        $menus = wp_get_nav_menus();
        
        foreach ($menus as $menu) {
            $menu_items = wp_get_nav_menu_items($menu->term_id);
            
            foreach ($menu_items as $item) {
                $updated = false;
                $new_title = $item->title;
                
                // 替换菜单项中的占位符文本
                if (stripos($item->title, 'Company Name') !== false) {
                    $new_title = str_ireplace('Company Name', $replacement_data['brand'], $item->title);
                    $updated = true;
                } elseif (stripos($item->title, 'Your Company') !== false) {
                    $new_title = str_ireplace('Your Company', $replacement_data['brand'], $item->title);
                    $updated = true;
                }
                
                // 如果标题发生了变化，更新菜单项
                if ($updated && $new_title !== $item->title) {
                    wp_update_nav_menu_item($menu->term_id, $item->ID, array(
                        'menu-item-title' => $new_title
                    ));
                }
            }
        }
    }
    
    private function update_menu_items($menu_items) {
        // 获取或创建主菜单
        $menu_name = 'Main Menu';
        $menu = wp_get_nav_menu_object($menu_name);
        
        if (!$menu) {
            $menu_id = wp_create_nav_menu($menu_name);
        } else {
            $menu_id = $menu->term_id;
            // 清空现有菜单项
            $existing_items = wp_get_nav_menu_items($menu_id);
            foreach ($existing_items as $item) {
                wp_delete_post($item->ID, true);
            }
        }
        
        if (is_wp_error($menu_id)) {
            return;
        }
        
        // 添加新菜单项
        $order = 1;
        foreach ($menu_items as $item) {
            $page = $this->find_page_by_slug($item['slug']);
            if ($page) {
                wp_update_nav_menu_item($menu_id, 0, array(
                    'menu-item-title' => $item['title'],
                    'menu-item-object-id' => $page->ID,
                    'menu-item-object' => 'page',
                    'menu-item-type' => 'post_type',
                    'menu-item-status' => 'publish',
                    'menu-item-position' => $order++
                ));
            }
        }
        
        // 设置为主菜单
        $locations = get_theme_mod('nav_menu_locations');
        $locations['primary'] = $menu_id;
        set_theme_mod('nav_menu_locations', $locations);
    }
    
    private function count_changes($generated_content) {
        $count = 0;
        
        // 计算页面更改数量
        if (isset($generated_content['pages'])) {
            $count += count($generated_content['pages']);
        }
        
        // 计算菜单项更改数量
        if (isset($generated_content['menu_items'])) {
            $count += count($generated_content['menu_items']);
        }
        
        // 网站信息更改
        $count += 2; // title + tagline
        
        return $count;
    }
    
    private function create_backup() {
        $backup_data = array(
            'timestamp' => current_time('mysql'),
            'site_title' => get_option('blogname'),
            'site_tagline' => get_option('blogdescription'),
            'pages' => array(),
            'menus' => array()
        );
        
        // 备份页面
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
        $backup_key = 'atr_backup_' . time();
        update_option($backup_key, $backup_data);
        
        // 清理旧备份
        $this->cleanup_old_backups();
        
        return $backup_key;
    }
    
    private function cleanup_old_backups() {
        global $wpdb;
        
        $backups = $wpdb->get_results(
            "SELECT option_name FROM {$wpdb->options} 
             WHERE option_name LIKE 'atr_backup_%' 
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
        
        // 恢复网站信息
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
             WHERE option_name LIKE 'atr_backup_%' 
             ORDER BY option_id DESC LIMIT 10"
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