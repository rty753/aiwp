<?php
/**
 * 精确内容替换器 - 只替换数据库中的文字内容
 * 
 * @package Astra_Template_Replacer
 */

if (!defined('ABSPATH')) {
    exit;
}

class ATR_Content_Replacer_V2 {
    
    public function __construct() {
        // 构造函数
    }
    
    public function replace_template_content($company_info) {
        global $wpdb;
        
        try {
            $replacements = $this->prepare_replacements($company_info);
            
            // 1. 替换 wp_posts 表中的页面内容
            $this->replace_posts_content($replacements);
            
            // 2. 替换 wp_postmeta 表中的 Elementor 数据
            $this->replace_elementor_data($replacements);
            
            // 3. 替换网站基本设置
            $this->replace_site_settings($company_info);
            
            // 4. 替换主题定制器设置（如果有的话）
            $this->replace_customizer_settings($replacements);
            
            return array('success' => true, 'message' => '内容替换完成');
            
        } catch (Exception $e) {
            error_log('ATR Content Replacement Error: ' . $e->getMessage());
            return array('error' => true, 'message' => $e->getMessage());
        }
    }
    
    public function preview_replacements($company_info) {
        global $wpdb;
        
        $replacements = $this->prepare_replacements($company_info);
        $preview_data = array();
        
        // 分析将要替换的内容
        foreach ($replacements as $search => $replace) {
            // 在 wp_posts 中查找匹配的内容
            $posts = $wpdb->get_results($wpdb->prepare(
                "SELECT ID, post_title, post_content FROM {$wpdb->posts} 
                 WHERE post_type = 'page' 
                 AND post_status = 'publish' 
                 AND (post_content LIKE %s OR post_title LIKE %s)",
                '%' . $wpdb->esc_like($search) . '%',
                '%' . $wpdb->esc_like($search) . '%'
            ));
            
            if (!empty($posts)) {
                $preview_data[] = array(
                    'search' => $search,
                    'replace' => $replace,
                    'affected_posts' => count($posts),
                    'posts' => array_map(function($post) {
                        return array('id' => $post->ID, 'title' => $post->post_title);
                    }, $posts)
                );
            }
        }
        
        return $preview_data;
    }
    
    private function prepare_replacements($company_info) {
        // 准备要替换的文本对应关系
        return array(
            // 公司名称相关
            'Company Name' => $company_info['brand'],
            'Your Company' => $company_info['brand'],
            'Sample Company' => $company_info['brand'],
            'COMPANY NAME' => strtoupper($company_info['brand']),
            
            // 业务名称
            'Business Name' => $company_info['title'],
            'Your Business' => $company_info['title'],
            
            // Lorem ipsum 替换
            'Lorem ipsum dolor sit amet, consectetur adipiscing elit.' => $company_info['description'],
            'Lorem ipsum dolor sit amet' => $company_info['description'],
            'Sample text goes here.' => $company_info['description'],
            'Your content goes here.' => $company_info['description'],
            'This is sample text.' => $company_info['description'],
            
            // 联系信息
            'contact@example.com' => $this->extract_email($company_info['contact']),
            'info@yourcompany.com' => $this->extract_email($company_info['contact']),
            'hello@company.com' => $this->extract_email($company_info['contact']),
            '+1 (555) 123-4567' => $this->extract_phone($company_info['contact']),
            '555-123-4567' => $this->extract_phone($company_info['contact']),
            '123 Main Street, City, State 12345' => $this->extract_address($company_info['contact']),
            'Your Address Here' => $this->extract_address($company_info['contact']),
        );
    }
    
    private function replace_posts_content($replacements) {
        global $wpdb;
        
        foreach ($replacements as $search => $replace) {
            if (empty($replace)) continue;
            
            // 更新 post_content
            $wpdb->query($wpdb->prepare(
                "UPDATE {$wpdb->posts} 
                 SET post_content = REPLACE(post_content, %s, %s) 
                 WHERE post_type = 'page' 
                 AND post_status = 'publish'",
                $search,
                $replace
            ));
            
            // 更新 post_title (如果需要)
            $wpdb->query($wpdb->prepare(
                "UPDATE {$wpdb->posts} 
                 SET post_title = REPLACE(post_title, %s, %s) 
                 WHERE post_type = 'page' 
                 AND post_status = 'publish'",
                $search,
                $replace
            ));
        }
    }
    
    private function replace_elementor_data($replacements) {
        global $wpdb;
        
        // 获取所有包含 Elementor 数据的页面
        $elementor_pages = $wpdb->get_results(
            "SELECT post_id, meta_value FROM {$wpdb->postmeta} 
             WHERE meta_key = '_elementor_data' 
             AND meta_value != ''"
        );
        
        foreach ($elementor_pages as $page) {
            $elementor_data = $page->meta_value;
            $updated = false;
            
            // 在 Elementor 数据中进行文本替换
            foreach ($replacements as $search => $replace) {
                if (empty($replace)) continue;
                
                if (strpos($elementor_data, $search) !== false) {
                    $elementor_data = str_replace($search, $replace, $elementor_data);
                    $updated = true;
                }
            }
            
            // 如果有更新，保存回数据库
            if ($updated) {
                $wpdb->update(
                    $wpdb->postmeta,
                    array('meta_value' => $elementor_data),
                    array('post_id' => $page->post_id, 'meta_key' => '_elementor_data')
                );
            }
        }
    }
    
    private function replace_site_settings($company_info) {
        // 更新网站标题和描述
        update_option('blogname', $company_info['title']);
        update_option('blogdescription', $company_info['description']);
    }
    
    private function replace_customizer_settings($replacements) {
        global $wpdb;
        
        // 替换主题定制器中可能包含的文本
        $customizer_options = $wpdb->get_results(
            "SELECT option_name, option_value FROM {$wpdb->options} 
             WHERE option_name LIKE 'theme_mods_%' 
             OR option_name LIKE 'astra_%'"
        );
        
        foreach ($customizer_options as $option) {
            $option_value = $option->option_value;
            $updated = false;
            
            foreach ($replacements as $search => $replace) {
                if (empty($replace)) continue;
                
                if (strpos($option_value, $search) !== false) {
                    $option_value = str_replace($search, $replace, $option_value);
                    $updated = true;
                }
            }
            
            if ($updated) {
                update_option($option->option_name, maybe_unserialize($option_value));
            }
        }
    }
    
    private function extract_phone($contact_info) {
        if (preg_match('/(?:电话|手机|tel|phone)[:：]\s*([0-9\s\-\+\(\)]+)/i', $contact_info, $matches)) {
            return trim($matches[1]);
        }
        return '';
    }
    
    private function extract_email($contact_info) {
        if (preg_match('/([a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,})/', $contact_info, $matches)) {
            return $matches[1];
        }
        return '';
    }
    
    private function extract_address($contact_info) {
        $lines = explode("\n", $contact_info);
        foreach ($lines as $line) {
            if (preg_match('/(?:地址|address)[:：]\s*(.+)/i', $line, $matches)) {
                return trim($matches[1]);
            }
        }
        return '';
    }
    
    public function get_replacement_statistics($company_info) {
        global $wpdb;
        
        $replacements = $this->prepare_replacements($company_info);
        $stats = array(
            'total_replacements' => 0,
            'affected_pages' => 0,
            'details' => array()
        );
        
        foreach ($replacements as $search => $replace) {
            if (empty($replace)) continue;
            
            // 统计将要替换的内容
            $count = $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->posts} 
                 WHERE post_type = 'page' 
                 AND post_status = 'publish' 
                 AND post_content LIKE %s",
                '%' . $wpdb->esc_like($search) . '%'
            ));
            
            if ($count > 0) {
                $stats['total_replacements'] += $count;
                $stats['details'][] = array(
                    'search' => $search,
                    'replace' => $replace,
                    'count' => $count
                );
            }
        }
        
        return $stats;
    }
}