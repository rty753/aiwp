<?php
/**
 * 模板检测器类 - 检测和分析Astra Starter Templates
 * 
 * @package Astra_Template_Replacer
 */

if (!defined('ABSPATH')) {
    exit;
}

class ATR_Template_Detector {
    
    private $common_placeholder_texts = array(
        'Lorem ipsum',
        'Sample Company',
        'Your Company',
        'Company Name',
        'Business Name',
        'Sample Text',
        'Placeholder',
        'Demo Content',
        'Example',
        'Template',
        'Starter',
        'Default'
    );
    
    private $template_patterns = array(
        'business' => array(
            'indicators' => array('business', 'corporate', 'company', 'professional', 'enterprise'),
            'common_sections' => array('about-us', 'services', 'team', 'contact')
        ),
        'agency' => array(
            'indicators' => array('agency', 'creative', 'design', 'portfolio', 'studio'),
            'common_sections' => array('portfolio', 'services', 'about', 'contact')
        ),
        'restaurant' => array(
            'indicators' => array('restaurant', 'food', 'menu', 'dining', 'cafe'),
            'common_sections' => array('menu', 'about', 'contact', 'reservation')
        ),
        'fitness' => array(
            'indicators' => array('fitness', 'gym', 'health', 'wellness', 'training'),
            'common_sections' => array('classes', 'trainers', 'about', 'contact')
        ),
        'tech' => array(
            'indicators' => array('technology', 'software', 'app', 'digital', 'tech'),
            'common_sections' => array('features', 'pricing', 'about', 'contact')
        )
    );
    
    public function get_current_template_info() {
        $template_info = array(
            'detected' => false,
            'template_name' => '',
            'template_type' => '',
            'pages' => array(),
            'replaceable_count' => 0,
            'replaceable_items' => array()
        );
        
        // 检测是否安装了Starter Templates插件
        if (!$this->is_starter_templates_active()) {
            return $template_info;
        }
        
        // 检测模板类型
        $template_type = $this->detect_template_type();
        if (!$template_type) {
            return $template_info;
        }
        
        $template_info['detected'] = true;
        $template_info['template_type'] = $template_type;
        $template_info['template_name'] = $this->get_template_display_name($template_type);
        
        // 获取页面信息
        $pages = $this->get_template_pages();
        $template_info['pages'] = array_keys($pages);
        
        // 分析可替换内容
        $replaceable_items = $this->find_replaceable_content($pages);
        $template_info['replaceable_items'] = $replaceable_items;
        $template_info['replaceable_count'] = count($replaceable_items);
        
        return $template_info;
    }
    
    private function is_starter_templates_active() {
        return is_plugin_active('astra-sites/astra-sites.php') || 
               is_plugin_active('astra-starter-sites/astra-starter-sites.php');
    }
    
    private function detect_template_type() {
        // 分析网站内容来判断模板类型
        $site_content = $this->get_site_content_sample();
        $site_title = get_bloginfo('name');
        $site_description = get_bloginfo('description');
        
        $all_content = strtolower($site_title . ' ' . $site_description . ' ' . $site_content);
        
        foreach ($this->template_patterns as $type => $pattern) {
            $score = 0;
            foreach ($pattern['indicators'] as $indicator) {
                if (strpos($all_content, $indicator) !== false) {
                    $score++;
                }
            }
            
            // 如果找到多个指标，认为匹配
            if ($score >= 2) {
                return $type;
            }
        }
        
        // 如果没有明确匹配，默认为business类型
        if ($this->has_placeholder_content()) {
            return 'business';
        }
        
        return false;
    }
    
    private function get_site_content_sample() {
        $pages = get_pages(array('number' => 5));
        $content = '';
        
        foreach ($pages as $page) {
            $content .= ' ' . $page->post_title . ' ' . strip_tags($page->post_content);
        }
        
        return substr($content, 0, 1000); // 限制长度
    }
    
    private function has_placeholder_content() {
        $pages = get_pages(array('number' => 10));
        
        foreach ($pages as $page) {
            $content = strtolower($page->post_title . ' ' . $page->post_content);
            
            foreach ($this->common_placeholder_texts as $placeholder) {
                if (strpos($content, strtolower($placeholder)) !== false) {
                    return true;
                }
            }
        }
        
        return false;
    }
    
    private function get_template_display_name($type) {
        $names = array(
            'business' => '商业/企业模板',
            'agency' => '创意机构模板',
            'restaurant' => '餐厅/美食模板',
            'fitness' => '健身/运动模板',
            'tech' => '科技/软件模板'
        );
        
        return isset($names[$type]) ? $names[$type] : '通用模板';
    }
    
    private function get_template_pages() {
        $pages = get_pages();
        $template_pages = array();
        
        foreach ($pages as $page) {
            $template_pages[$page->post_name] = array(
                'id' => $page->ID,
                'title' => $page->post_title,
                'content' => $page->post_content,
                'slug' => $page->post_name
            );
        }
        
        return $template_pages;
    }
    
    private function find_replaceable_content($pages) {
        $replaceable_items = array();
        
        // 网站标题和描述
        $replaceable_items[] = array(
            'type' => 'site_info',
            'location' => 'site_title',
            'current_value' => get_bloginfo('name'),
            'description' => '网站标题'
        );
        
        $replaceable_items[] = array(
            'type' => 'site_info',
            'location' => 'site_description',
            'current_value' => get_bloginfo('description'),
            'description' => '网站描述'
        );
        
        // 分析页面内容
        foreach ($pages as $slug => $page) {
            $content_items = $this->analyze_page_content($page);
            $replaceable_items = array_merge($replaceable_items, $content_items);
        }
        
        // 分析菜单
        $menu_items = $this->analyze_menus();
        $replaceable_items = array_merge($replaceable_items, $menu_items);
        
        return $replaceable_items;
    }
    
    private function analyze_page_content($page) {
        $items = array();
        $content = $page['content'];
        
        // 检查是否包含占位符文本
        foreach ($this->common_placeholder_texts as $placeholder) {
            if (stripos($content, $placeholder) !== false) {
                $items[] = array(
                    'type' => 'page_content',
                    'location' => 'page_' . $page['id'],
                    'page_title' => $page['title'],
                    'current_value' => $this->extract_content_snippet($content, $placeholder),
                    'description' => '页面内容: ' . $page['title'],
                    'placeholder_found' => $placeholder
                );
                break; // 每页只记录一次
            }
        }
        
        // 检查标题是否为默认值
        $default_titles = array('Home', 'About', 'Contact', 'Services', 'Sample Page');
        if (in_array($page['title'], $default_titles)) {
            $items[] = array(
                'type' => 'page_title',
                'location' => 'page_title_' . $page['id'],
                'current_value' => $page['title'],
                'description' => '页面标题: ' . $page['title']
            );
        }
        
        return $items;
    }
    
    private function analyze_menus() {
        $items = array();
        $menus = wp_get_nav_menus();
        
        foreach ($menus as $menu) {
            $menu_items = wp_get_nav_menu_items($menu->term_id);
            if ($menu_items) {
                foreach ($menu_items as $menu_item) {
                    // 检查菜单项是否为默认值
                    $default_menu_items = array('Home', 'About', 'Contact', 'Services', 'Sample');
                    if (in_array($menu_item->title, $default_menu_items)) {
                        $items[] = array(
                            'type' => 'menu_item',
                            'location' => 'menu_item_' . $menu_item->ID,
                            'current_value' => $menu_item->title,
                            'description' => '菜单项: ' . $menu_item->title,
                            'menu_name' => $menu->name
                        );
                    }
                }
            }
        }
        
        return $items;
    }
    
    private function extract_content_snippet($content, $placeholder, $length = 100) {
        $pos = stripos($content, $placeholder);
        if ($pos !== false) {
            $start = max(0, $pos - 50);
            $snippet = substr(strip_tags($content), $start, $length);
            return '...' . trim($snippet) . '...';
        }
        
        return substr(strip_tags($content), 0, $length) . '...';
    }
    
    public function get_template_suggestions($company_info) {
        $template_type = $this->detect_template_type();
        
        $suggestions = array(
            'pages_to_update' => array(),
            'content_strategy' => array(),
            'seo_keywords' => array()
        );
        
        // 根据模板类型提供建议
        if (isset($this->template_patterns[$template_type])) {
            $pattern = $this->template_patterns[$template_type];
            
            foreach ($pattern['common_sections'] as $section) {
                $suggestions['pages_to_update'][] = $this->get_section_update_suggestion($section, $company_info);
            }
        }
        
        return $suggestions;
    }
    
    private function get_section_update_suggestion($section, $company_info) {
        $suggestions = array(
            'about-us' => '更新为公司简介和团队信息',
            'services' => '替换为实际服务内容',
            'contact' => '更新联系方式和地址',
            'portfolio' => '展示实际作品案例',
            'menu' => '更新为真实菜单内容',
            'features' => '突出产品特色功能',
            'pricing' => '设置实际价格方案'
        );
        
        return array(
            'section' => $section,
            'suggestion' => isset($suggestions[$section]) ? $suggestions[$section] : '更新为实际内容'
        );
    }
    
    public function validate_template_compatibility() {
        $issues = array();
        
        // 检查主题兼容性
        if (!$this->is_astra_theme()) {
            $issues[] = '当前主题不是Astra主题';
        }
        
        // 检查Starter Templates插件
        if (!$this->is_starter_templates_active()) {
            $issues[] = 'Starter Templates插件未激活';
        }
        
        // 检查是否有页面内容
        $pages = get_pages();
        if (empty($pages)) {
            $issues[] = '网站没有页面内容';
        }
        
        return array(
            'compatible' => empty($issues),
            'issues' => $issues
        );
    }
    
    private function is_astra_theme() {
        $theme = wp_get_theme();
        return $theme->get('Name') === 'Astra' || $theme->get('Template') === 'astra';
    }
}