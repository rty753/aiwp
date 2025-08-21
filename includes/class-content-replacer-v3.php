<?php
/**
 * 智能内容替换器 - 使用Claude生成完整网站内容并替换数据库
 * 
 * @package Astra_Template_Replacer
 */

if (!defined('ABSPATH')) {
    exit;
}

class ATR_Content_Replacer_V3 {
    
    private $claude_api;
    
    public function __construct() {
        $this->claude_api = new ATR_Claude_API();
    }
    
    public function replace_template_content($company_info) {
        global $wpdb;
        
        try {
            // 1. 首先清理现有的混合内容
            $this->clean_existing_mixed_content();
            
            // 2. 使用Claude生成完整的网站内容
            $generated_content = $this->generate_website_content($company_info);
            
            if (!$generated_content || isset($generated_content['error'])) {
                return array('error' => true, 'message' => $generated_content['error'] ?? '内容生成失败');
            }
            
            // 3. 更新网站基本信息
            update_option('blogname', $company_info['title']);
            update_option('blogdescription', $company_info['description']);
            
            // 4. 替换数据库中的所有相关内容
            $this->replace_all_content($generated_content, $company_info);
            
            return array('success' => true, 'message' => '网站内容已成功更新！');
            
        } catch (Exception $e) {
            error_log('ATR Content Replacement Error: ' . $e->getMessage());
            return array('error' => true, 'message' => 'PHP错误: ' . $e->getMessage());
        }
    }
    
    private function generate_website_content($company_info) {
        $prompt = $this->build_content_prompt($company_info);
        $response = $this->claude_api->send_message($prompt);
        
        if ($response['error']) {
            return array('error' => $response['message']);
        }
        
        // 解析Claude的响应
        return $this->parse_claude_response($response['message'], $company_info);
    }
    
    private function build_content_prompt($company_info) {
        $prompt = "我需要你为一个网站生成完整的中文内容。以下是公司信息：

公司名称: {$company_info['title']}
品牌名称: {$company_info['brand']}
公司简介: {$company_info['description']}
联系信息: {$company_info['contact']}

请为这个公司生成以下多种类型的内容，并合理分配标题层级（H1-H6）：

1. 网站标题和标语（多个版本）
2. 结构化的页面内容（包含合适的标题层级）
3. 不同长度的内容变体
4. SEO友好的描述文本

要求：
- 内容要专业、吸引人、符合SEO标准
- 突出公司的专业性和可信度
- 语言流畅自然，中文表达地道
- 每段内容都要独特，避免重复
- 合理使用标题层级：H1用于页面主标题，H2用于主要章节，H3-H6用于子章节
- 不要包含具体的联系方式（我会单独处理）

请严格按照以下格式输出，注意每个内容都要是独一无二的：

=== 主标题 ===
[公司主标题，简洁有力，适合H1使用]

=== 副标题 ===
[公司副标题或标语，适合H2使用]

=== 短介绍 ===
[1句话的公司简介，适合小空间显示]

=== 首页欢迎 ===
[首页欢迎标语，吸引人的开场白]

=== 首页介绍 ===
[2-3段首页介绍内容，包含H3小标题的结构化内容]

=== 关于我们标题 ===
[关于我们页面的H2标题]

=== 关于我们内容 ===
[3-4段关于我们的详细内容，包含H3-H4子标题]

=== 服务标题 ===
[服务页面的H2主标题]

=== 服务特色 ===
[服务特色介绍，包含结构化的H3-H4小标题]

=== 产品优势标题 ===
[产品优势的H3标题]

=== 产品优势内容 ===
[产品或服务优势详细描述]

=== 团队标题 ===
[团队页面的H2标题]

=== 专业团队 ===
[团队介绍内容，包含H3-H4结构]

=== 联系标题 ===
[联系页面的H2标题]

=== 联系邀请 ===
[联系页面的邀请内容]

=== SEO描述 ===
[适合搜索引擎的描述文本，简短精准]

=== 业务范围标题 ===
[业务范围的H3标题]

=== 业务范围 ===
[业务范围详细描述]

=== 价值观标题 ===
[公司价值观的H3标题]

=== 价值观内容 ===
[公司价值观和理念描述]";

        return $prompt;
    }
    
    private function parse_claude_response($response, $company_info) {
        $content = array();
        
        // 解析Claude生成的丰富内容 - 包含更多结构化内容
        $content['main_title'] = $this->extract_section($response, '主标题') ?: $company_info['title'];
        $content['sub_title'] = $this->extract_section($response, '副标题') ?: $company_info['description'];
        $content['short_intro'] = $this->extract_section($response, '短介绍') ?: $this->get_fallback_content('short_intro', $company_info);
        $content['home_hero'] = $this->extract_section($response, '首页欢迎') ?: $this->get_fallback_content('home_hero', $company_info);
        $content['home_intro'] = $this->extract_section($response, '首页介绍') ?: $this->get_fallback_content('home_intro', $company_info);
        
        // 关于我们相关内容
        $content['about_title'] = $this->extract_section($response, '关于我们标题') ?: '关于我们';
        $content['about_content'] = $this->extract_section($response, '关于我们内容') ?: $this->get_fallback_content('about_content', $company_info);
        
        // 服务相关内容
        $content['services_title'] = $this->extract_section($response, '服务标题') ?: '我们的服务';
        $content['services_content'] = $this->extract_section($response, '服务特色') ?: $this->get_fallback_content('services_content', $company_info);
        
        // 产品优势
        $content['advantages_title'] = $this->extract_section($response, '产品优势标题') ?: '产品优势';
        $content['product_advantages'] = $this->extract_section($response, '产品优势内容') ?: $this->get_fallback_content('product_advantages', $company_info);
        
        // 团队相关
        $content['team_title'] = $this->extract_section($response, '团队标题') ?: '我们的团队';
        $content['team_intro'] = $this->extract_section($response, '专业团队') ?: $this->get_fallback_content('team_intro', $company_info);
        
        // 联系相关
        $content['contact_title'] = $this->extract_section($response, '联系标题') ?: '联系我们';
        $content['contact_intro'] = $this->extract_section($response, '联系邀请') ?: $this->get_fallback_content('contact_intro', $company_info);
        
        // 业务范围
        $content['business_title'] = $this->extract_section($response, '业务范围标题') ?: '业务范围';
        $content['business_scope'] = $this->extract_section($response, '业务范围') ?: $this->get_fallback_content('business_scope', $company_info);
        
        // 价值观
        $content['values_title'] = $this->extract_section($response, '价值观标题') ?: '我们的价值观';
        $content['values_content'] = $this->extract_section($response, '价值观内容') ?: $this->get_fallback_content('values_content', $company_info);
        
        // SEO内容
        $content['seo_description'] = $this->extract_section($response, 'SEO描述') ?: $this->get_fallback_content('seo_description', $company_info);
        
        return $content;
    }
    
    private function extract_section($response, $section_name) {
        // 简单的文本提取
        if (strpos($response, "=== {$section_name} ===") !== false) {
            $start = strpos($response, "=== {$section_name} ===");
            if ($start !== false) {
                $start += strlen("=== {$section_name} ===");
                $end = strpos($response, "===", $start);
                if ($end === false) {
                    $end = strlen($response);
                }
                $content = substr($response, $start, $end - $start);
                return trim($content);
            }
        }
        return false;
    }
    
    private function get_fallback_content($type, $company_info) {
        $fallbacks = array(
            'short_intro' => "{$company_info['brand']} - {$company_info['description']}",
            'home_hero' => "欢迎来到{$company_info['brand']} - 您值得信赖的合作伙伴",
            'home_intro' => "{$company_info['title']}致力于为客户提供优质的服务。我们拥有专业的团队和丰富的经验，始终以客户满意为目标。凭借多年的行业经验，我们已经为众多客户提供了卓越的解决方案。",
            'about_content' => "{$company_info['title']}成立以来，始终专注于{$company_info['description']}。我们的团队由经验丰富的专业人士组成，致力于为每一位客户提供个性化的解决方案。我们秉承诚信、专业、创新的理念，不断提升服务质量，与客户共同成长。",
            'services_content' => "我们提供全方位的专业服务，涵盖{$company_info['description']}等多个领域。无论您有什么需求，我们都能为您提供最适合的解决方案。我们的服务团队具备深厚的专业知识和丰富的实践经验。",
            'product_advantages' => "{$company_info['brand']}的优势在于我们深入理解客户需求，提供定制化的解决方案。我们注重质量、追求卓越，确保每一个项目都能达到客户的期望。",
            'team_intro' => "我们拥有一支专业、敬业的团队，每位成员都在各自的领域具备深厚的专业知识。团队协作能力强，致力于为客户提供最优质的服务体验。",
            'contact_intro' => "如果您对我们的服务感兴趣，欢迎随时与我们取得联系。我们期待与您合作，共同创造美好的未来。",
            'seo_description' => "{$company_info['title']}专业提供{$company_info['description']}服务，拥有丰富经验和优质团队，致力于为客户创造价值。",
            'business_scope' => "我们的业务范围涵盖{$company_info['description']}，为不同行业的客户提供专业化的服务支持。"
        );
        
        return $fallbacks[$type] ?? $company_info['description'];
    }
    
    private function replace_all_content($generated_content, $company_info) {
        global $wpdb;
        
        // 1. 动态查找所有占位符内容
        $placeholder_patterns = $this->find_placeholder_content();
        
        // 2. 准备丰富的替换映射
        $replacements = $this->build_replacement_mappings($generated_content, $company_info, $placeholder_patterns);
        
        // 3. 执行智能批量替换
        $this->execute_smart_replacements($replacements);
    }
    
    private function find_placeholder_content() {
        global $wpdb;
        
        $placeholders = array();
        
        // 全面的占位符模式 - 涵盖所有可能的情况
        $placeholder_patterns = array(
            // 经典Lorem Ipsum
            'Lorem ipsum%', 'lorem ipsum%', 'LOREM IPSUM%',
            '%Lorem%', '%lorem%', '%LOREM%',
            
            // 通用占位符
            '%sample%', '%Sample%', '%SAMPLE%',
            '%demo%', '%Demo%', '%DEMO%',
            '%placeholder%', '%Placeholder%', '%PLACEHOLDER%',
            '%example%', '%Example%', '%EXAMPLE%',
            '%dummy%', '%Dummy%', '%DUMMY%',
            '%test%', '%Test%', '%TEST%',
            '%default%', '%Default%', '%DEFAULT%',
            
            // 公司相关
            '%your company%', '%Your Company%', '%YOUR COMPANY%',
            '%company name%', '%Company Name%', '%COMPANY NAME%',
            '%business name%', '%Business Name%', '%BUSINESS NAME%',
            '%your business%', '%Your Business%', '%YOUR BUSINESS%',
            '%organization%', '%Organization%', '%ORGANIZATION%',
            '%brand name%', '%Brand Name%', '%BRAND NAME%',
            
            // 网站内容
            '%welcome to%', '%Welcome to%', '%WELCOME TO%',
            '%about us%', '%About Us%', '%ABOUT US%',
            '%our services%', '%Our Services%', '%OUR SERVICES%',
            '%contact us%', '%Contact Us%', '%CONTACT US%',
            '%learn more%', '%Learn More%', '%LEARN MORE%',
            '%get started%', '%Get Started%', '%GET STARTED%',
            
            // 联系信息
            '%@example.com%', '%@domain.com%', '%@yourcompany.com%',
            '%555-%', '%(555)%', '%123-%', '%(123)%',
            '%123 %street%', '%Main Street%', '%Your Address%',
            
            // Astra/Starter Templates特有
            '%astra%', '%Astra%', '%ASTRA%',
            '%starter%', '%Starter%', '%STARTER%',
            '%template%', '%Template%', '%TEMPLATE%',
            '%theme%', '%Theme%', '%THEME%',
            
            // Elementor相关
            '%elementor%', '%Elementor%', '%ELEMENTOR%',
            '%widget%', '%Widget%', '%WIDGET%',
            '%heading%', '%Heading%', '%HEADING%',
            '%button%', '%Button%', '%BUTTON%',
            
            // 具体常见的占位符文本
            'Add your%', 'Enter your%', 'Type your%',
            'Replace this%', 'Change this%', 'Update this%',
            'Your text here%', 'Your content%', 'Content goes here%',
            'Click here%', 'Read more%', 'View more%',
            
            // 数字和日期占位符
            '%2023%', '%2024%', '%2025%',
            '%123%', '%456%', '%999%',
            '%$%', '%price%', '%cost%'
        );
        
        // 检索所有页面和文章
        foreach ($placeholder_patterns as $pattern) {
            // 页面内容搜索
            $results = $wpdb->get_results($wpdb->prepare(
                "SELECT ID, post_title, post_content, post_type
                 FROM {$wpdb->posts} 
                 WHERE post_type IN ('page', 'post') 
                 AND post_status = 'publish' 
                 AND (post_content LIKE %s OR post_title LIKE %s)",
                $pattern, $pattern
            ));
            
            foreach ($results as $result) {
                $placeholders[] = array(
                    'type' => 'post_content',
                    'id' => $result->ID,
                    'content' => $result->post_content,
                    'title' => $result->post_title,
                    'post_type' => $result->post_type,
                    'pattern_found' => $pattern
                );
            }
        }
        
        // 检查Gutenberg块内容
        $placeholders = array_merge($placeholders, $this->find_gutenberg_placeholders());
        
        // 检查自定义字段
        $placeholders = array_merge($placeholders, $this->find_meta_placeholders());
        
        // 检查主题选项
        $placeholders = array_merge($placeholders, $this->find_theme_option_placeholders());
        
        return array_unique($placeholders, SORT_REGULAR);
    }
    
    private function find_gutenberg_placeholders() {
        global $wpdb;
        
        $placeholders = array();
        
        // 获取所有使用Gutenberg编辑器的页面
        $gutenberg_posts = $wpdb->get_results(
            "SELECT ID, post_title, post_content 
             FROM {$wpdb->posts} 
             WHERE post_type IN ('page', 'post') 
             AND post_status = 'publish' 
             AND post_content LIKE '%<!-- wp:%'"
        );
        
        foreach ($gutenberg_posts as $post) {
            // 解析Gutenberg块
            $blocks = parse_blocks($post->post_content);
            $this->analyze_gutenberg_blocks($blocks, $post->ID, $placeholders);
        }
        
        return $placeholders;
    }
    
    private function analyze_gutenberg_blocks($blocks, $post_id, &$placeholders) {
        foreach ($blocks as $block) {
            // 检查块内容
            if (!empty($block['innerHTML'])) {
                $content = strip_tags($block['innerHTML']);
                
                // 检查是否包含占位符
                $placeholder_texts = array(
                    'Lorem ipsum', 'Sample text', 'Your content', 'Add your text',
                    'Enter your content', 'Type something', 'Replace this',
                    'Company Name', 'Your Company', 'Business Name',
                    'About Us', 'Our Services', 'Contact Us', 'Learn More',
                    'Welcome to', 'Get Started', 'Click here', 'Read more',
                    'example.com', '555-', '(555)', 'Main Street',
                    'Sample', 'Demo', 'Test', 'Placeholder', 'Example'
                );
                
                foreach ($placeholder_texts as $placeholder) {
                    if (stripos($content, $placeholder) !== false) {
                        $placeholders[] = array(
                            'type' => 'gutenberg_block',
                            'post_id' => $post_id,
                            'block_name' => $block['blockName'] ?? 'unknown',
                            'content' => $content,
                            'placeholder_found' => $placeholder,
                            'innerHTML' => $block['innerHTML']
                        );
                        break; // 每个块只记录一次
                    }
                }
            }
            
            // 检查块属性中的占位符
            if (!empty($block['attrs'])) {
                foreach ($block['attrs'] as $attr_key => $attr_value) {
                    if (is_string($attr_value) && $this->contains_placeholder($attr_value)) {
                        $placeholders[] = array(
                            'type' => 'gutenberg_attr',
                            'post_id' => $post_id,
                            'block_name' => $block['blockName'] ?? 'unknown',
                            'attr_name' => $attr_key,
                            'content' => $attr_value
                        );
                    }
                }
            }
            
            // 递归检查嵌套块
            if (!empty($block['innerBlocks'])) {
                $this->analyze_gutenberg_blocks($block['innerBlocks'], $post_id, $placeholders);
            }
        }
    }
    
    private function find_meta_placeholders() {
        global $wpdb;
        
        $placeholders = array();
        
        // 检查页面和文章的自定义字段
        $meta_results = $wpdb->get_results(
            "SELECT pm.post_id, pm.meta_key, pm.meta_value, p.post_title
             FROM {$wpdb->postmeta} pm
             JOIN {$wpdb->posts} p ON pm.post_id = p.ID
             WHERE p.post_type IN ('page', 'post')
             AND p.post_status = 'publish'
             AND pm.meta_key NOT LIKE '\_%'
             AND pm.meta_value != ''"
        );
        
        foreach ($meta_results as $meta) {
            if ($this->contains_placeholder($meta->meta_value)) {
                $placeholders[] = array(
                    'type' => 'post_meta',
                    'post_id' => $meta->post_id,
                    'meta_key' => $meta->meta_key,
                    'content' => $meta->meta_value,
                    'post_title' => $meta->post_title
                );
            }
        }
        
        return $placeholders;
    }
    
    private function find_theme_option_placeholders() {
        global $wpdb;
        
        $placeholders = array();
        
        // 检查主题选项和定制器设置
        $option_patterns = array(
            'theme_mods_%',
            'astra_%',
            'customizer_%',
            'site_%',
            'blogname',
            'blogdescription'
        );
        
        foreach ($option_patterns as $pattern) {
            $options = $wpdb->get_results($wpdb->prepare(
                "SELECT option_name, option_value 
                 FROM {$wpdb->options} 
                 WHERE option_name LIKE %s 
                 AND option_value != ''",
                $pattern
            ));
            
            foreach ($options as $option) {
                if ($this->contains_placeholder($option->option_value)) {
                    $placeholders[] = array(
                        'type' => 'theme_option',
                        'option_name' => $option->option_name,
                        'content' => $option->option_value
                    );
                }
            }
        }
        
        return $placeholders;
    }
    
    private function contains_placeholder($text) {
        $placeholder_indicators = array(
            'lorem ipsum', 'sample', 'demo', 'placeholder', 'example', 
            'your company', 'company name', 'business name', 'test',
            'add your', 'enter your', 'type your', 'replace this',
            'content goes here', 'your text here', '@example.com',
            '555-', '(555)', 'main street', 'dummy', 'default'
        );
        
        $text_lower = strtolower($text);
        
        foreach ($placeholder_indicators as $indicator) {
            if (strpos($text_lower, $indicator) !== false) {
                return true;
            }
        }
        
        return false;
    }
    
    private function build_replacement_mappings($generated_content, $company_info, $placeholder_patterns) {
        $replacements = array();
        
        // 基础公司信息替换
        $basic_replacements = array(
            'Company Name' => $company_info['brand'],
            'Your Company' => $company_info['brand'],
            'Sample Company' => $company_info['brand'],
            'COMPANY NAME' => strtoupper($company_info['brand']),
            'Business Name' => $company_info['title'],
            'Your Business' => $company_info['title'],
            'Sample Business' => $company_info['title'],
        );
        
        // 标题替换 - 按层级分配
        $heading_replacements = array(
            // H1 级别标题
            'Main Title' => $generated_content['main_title'],
            'Page Title' => $generated_content['main_title'],
            'Site Title' => $generated_content['main_title'],
            'Main Heading' => $generated_content['main_title'],
            
            // H2 级别标题  
            'About Us' => $generated_content['about_title'],
            'Our Services' => $generated_content['services_title'],
            'Contact Us' => $generated_content['contact_title'],
            'Our Team' => $generated_content['team_title'],
            'Section Title' => $generated_content['about_title'],
            
            // H3-H4 级别标题
            'Product Advantages' => $generated_content['advantages_title'],
            'Business Scope' => $generated_content['business_title'],
            'Our Values' => $generated_content['values_title'],
            'Core Values' => $generated_content['values_title'],
            'Service Features' => $generated_content['advantages_title'],
            'Why Choose Us' => $generated_content['advantages_title'],
        );
        
        // 短文本替换
        $short_patterns = array(
            'Lorem ipsum' => $generated_content['short_intro'],
            'Sample headline' => $generated_content['home_hero'],
            'Your headline' => $generated_content['home_hero'],
            'Welcome to' => $generated_content['home_hero'],
            'Brief intro' => $generated_content['short_intro'],
            'Company tagline' => $generated_content['sub_title'],
        );
        
        // 中等长度文本替换
        $medium_patterns = array(
            'Lorem ipsum dolor sit amet' => $generated_content['home_intro'],
            'Sample text goes here' => $generated_content['home_intro'],
            'Your content description' => $generated_content['short_intro'],
            'Business description' => $generated_content['seo_description'],
            'Service overview' => $generated_content['services_content'],
            'Company introduction' => $generated_content['about_content'],
        );
        
        // 长文本替换 - 确保内容不重复，精确匹配完整Lorem Ipsum
        $long_patterns = array(
            // 完整的Lorem Ipsum段落
            'Lorem ipsum dolor sit amet, consectetur adipiscing elit. Ut elit tellus, luctus nec ullamcorper mattis, pulvinar dapibus leo.' => $generated_content['home_intro'],
            'Lorem ipsum dolor sit amet, consectetur adipiscing elit, sed do eiusmod tempor incididunt ut labore et dolore magna aliqua. Ut enim ad minim veniam, quis nostrud exercitation ullamco laboris nisi ut aliquip ex ea commodo consequat. Duis aute irure dolor in reprehenderit.' => $generated_content['about_content'],
            'Lorem ipsum dolor sit amet, consectetur adipiscing elit.' => $generated_content['short_intro'],
            'Lorem ipsum dolor sit amet, consectetur adipiscing elit, sed do eiusmod tempor incididunt ut labore et dolore magna aliqua.' => $generated_content['services_content'],
            'Lorem ipsum dolor sit amet' => $generated_content['short_intro'],
            
            // 常见的模板文本
            'This is sample text. You can replace this with your own content.' => $generated_content['services_content'],
            'Sample text goes here. Replace this with your actual content.' => $generated_content['about_content'],
            'Your content goes here. This is just placeholder text.' => $generated_content['business_scope'],
            'Add your content here. This is just a sample text.' => $generated_content['product_advantages'],
            'Click edit button to change this text.' => $generated_content['short_intro'],
            
            // 页面特定内容
            'About us content goes here' => $generated_content['about_content'],
            'Learn more about our company' => $generated_content['values_content'],
            'Our story begins here' => $generated_content['about_content'],
            'Our services include' => $generated_content['services_content'],
            'We provide quality services' => $generated_content['services_content'],
            'Service description goes here' => $generated_content['services_content'],
            'Team description' => $generated_content['team_intro'],
            'Meet our team' => $generated_content['team_intro'],
            'Professional team introduction' => $generated_content['team_intro'],
            'Company values and mission' => $generated_content['values_content'],
            'What we believe in' => $generated_content['values_content'],
            'Business scope and services' => $generated_content['business_scope'],
            'Our expertise covers' => $generated_content['business_scope'],
            'Competitive advantages' => $generated_content['product_advantages'],
            'Why choose our services' => $generated_content['product_advantages'],
            
            // 通用占位符文本
            'Sample content goes here' => $generated_content['home_intro'],
            'Placeholder text content' => $generated_content['short_intro'],
            'Replace with your content' => $generated_content['short_intro'],
            'Enter your text here' => $generated_content['short_intro'],
            'Content placeholder' => $generated_content['short_intro'],
        );
        
        // 联系信息替换
        $contact_replacements = array(
            'contact@example.com' => $this->extract_email($company_info['contact']),
            'info@yourcompany.com' => $this->extract_email($company_info['contact']),
            'hello@company.com' => $this->extract_email($company_info['contact']),
            'email@domain.com' => $this->extract_email($company_info['contact']),
            '+1 (555) 123-4567' => $this->extract_phone($company_info['contact']),
            '555-123-4567' => $this->extract_phone($company_info['contact']),
            '(555) 123-4567' => $this->extract_phone($company_info['contact']),
            '123-456-7890' => $this->extract_phone($company_info['contact']),
            '123 Main Street, City, State 12345' => $this->extract_address($company_info['contact']),
            'Your Address Here' => $this->extract_address($company_info['contact']),
            '1234 Sample Street, City, State 12345' => $this->extract_address($company_info['contact']),
        );
        
        // 合并所有替换映射
        $replacements = array_merge(
            $basic_replacements,
            $heading_replacements,
            $short_patterns,
            $medium_patterns,
            $long_patterns,
            $contact_replacements
        );
        
        // 移除空值并确保内容唯一性
        $replacements = array_filter($replacements, function($value) {
            return !empty($value);
        });
        
        return $replacements;
    }
    
    private function execute_smart_replacements($replacements) {
        global $wpdb;
        
        // 内容使用追踪，防止重复
        $used_content = array();
        
        foreach ($replacements as $search => $replace) {
            if (empty($replace)) continue;
            
            // 检查内容是否已经使用过，如果是则稍作变化
            $unique_replace = $this->ensure_unique_content($replace, $used_content);
            $used_content[] = $unique_replace;
            
            // 1. 替换页面内容 (wp_posts) - 包括Gutenberg块
            $this->replace_in_posts_advanced($search, $unique_replace);
            
            // 2. 替换页面标题
            $this->replace_in_post_titles($search, $unique_replace);
            
            // 3. 替换 Elementor 数据
            $this->replace_in_elementor_data($search, $unique_replace);
            
            // 4. 替换其他meta数据
            $this->replace_in_post_meta_advanced($search, $unique_replace);
            
            // 5. 替换主题选项和定制器设置
            $this->replace_in_options_advanced($search, $unique_replace);
            
            // 6. 替换菜单项
            $this->replace_in_menu_items($search, $unique_replace);
            
            // 7. 替换Gutenberg块属性
            $this->replace_in_gutenberg_blocks($search, $unique_replace);
            
            // 8. 替换自定义字段
            $this->replace_in_custom_fields($search, $unique_replace);
        }
        
        // 执行后处理，确保内容结构正确
        $this->post_process_content();
        
        // 清除缓存
        $this->clear_all_caches();
    }
    
    private function replace_in_posts_advanced($search, $replace) {
        global $wpdb;
        
        // 获取所有需要更新的页面
        $posts = $wpdb->get_results(
            "SELECT ID, post_content, post_title 
             FROM {$wpdb->posts} 
             WHERE post_type IN ('page', 'post') 
             AND post_status = 'publish'"
        );
        
        foreach ($posts as $post) {
            $updated_content = $post->post_content;
            $updated_title = $post->post_title;
            $content_changed = false;
            
            // 先处理完整的Lorem Ipsum段落替换
            $updated_content = $this->replace_lorem_paragraphs($updated_content, $replace);
            
            // 然后处理具体的搜索词替换
            if (stripos($updated_content, $search) !== false || stripos($updated_title, $search) !== false) {
                
                // 多种替换策略
                $search_variants = array(
                    $search,
                    strtolower($search),
                    strtoupper($search),
                    ucfirst(strtolower($search)),
                    ucwords(strtolower($search))
                );
                
                foreach ($search_variants as $variant) {
                    // 内容替换 - 完整替换，避免部分替换
                    if (stripos($updated_content, $variant) !== false) {
                        $updated_content = str_ireplace($variant, $replace, $updated_content);
                        $content_changed = true;
                    }
                    
                    // 标题替换
                    if (stripos($updated_title, $variant) !== false) {
                        $updated_title = str_ireplace($variant, $replace, $updated_title);
                        $content_changed = true;
                    }
                }
            }
            
            // 清理混合内容（中文+英文Lorem Ipsum）
            $updated_content = $this->clean_mixed_content($updated_content);
            
            // 更新数据库
            if ($updated_content !== $post->post_content || $updated_title !== $post->post_title) {
                $wpdb->update(
                    $wpdb->posts,
                    array(
                        'post_content' => $updated_content,
                        'post_title' => $updated_title
                    ),
                    array('ID' => $post->ID),
                    array('%s', '%s'),
                    array('%d')
                );
            }
        }
    }
    
    private function replace_in_post_meta_advanced($search, $replace) {
        global $wpdb;
        
        $search_variants = array($search, strtolower($search), strtoupper($search));
        
        foreach ($search_variants as $variant) {
            // 替换所有相关的meta字段
            $wpdb->query($wpdb->prepare(
                "UPDATE {$wpdb->postmeta} 
                 SET meta_value = REPLACE(meta_value, %s, %s) 
                 WHERE (meta_key LIKE '%content%' 
                    OR meta_key LIKE '%text%'
                    OR meta_key LIKE '%description%'
                    OR meta_key LIKE '%title%'
                    OR meta_key LIKE '%heading%'
                    OR meta_key LIKE '%caption%'
                    OR meta_key LIKE '%alt%'
                    OR meta_key LIKE '%excerpt%')
                 AND meta_value LIKE %s",
                $variant, $replace, '%' . $wpdb->esc_like($variant) . '%'
            ));
        }
    }
    
    private function replace_in_options_advanced($search, $replace) {
        global $wpdb;
        
        $search_variants = array($search, strtolower($search), strtoupper($search));
        
        foreach ($search_variants as $variant) {
            // 更全面的主题选项替换
            $wpdb->query($wpdb->prepare(
                "UPDATE {$wpdb->options} 
                 SET option_value = REPLACE(option_value, %s, %s) 
                 WHERE (option_name LIKE 'theme_mods_%'
                    OR option_name LIKE 'astra_%'
                    OR option_name LIKE 'custom_%'
                    OR option_name LIKE '%customizer%'
                    OR option_name LIKE 'widget_%'
                    OR option_name = 'blogname'
                    OR option_name = 'blogdescription')
                 AND option_value LIKE %s",
                $variant, $replace, '%' . $wpdb->esc_like($variant) . '%'
            ));
        }
    }
    
    private function replace_in_gutenberg_blocks($search, $replace) {
        global $wpdb;
        
        // 获取所有使用Gutenberg的页面
        $gutenberg_posts = $wpdb->get_results(
            "SELECT ID, post_content 
             FROM {$wpdb->posts} 
             WHERE post_type IN ('page', 'post') 
             AND post_status = 'publish' 
             AND post_content LIKE '%<!-- wp:%'"
        );
        
        foreach ($gutenberg_posts as $post) {
            $blocks = parse_blocks($post->post_content);
            $updated_blocks = $this->replace_in_blocks_recursive($blocks, $search, $replace);
            
            if ($updated_blocks !== $blocks) {
                $updated_content = serialize_blocks($updated_blocks);
                
                $wpdb->update(
                    $wpdb->posts,
                    array('post_content' => $updated_content),
                    array('ID' => $post->ID)
                );
            }
        }
    }
    
    private function replace_in_blocks_recursive($blocks, $search, $replace) {
        foreach ($blocks as &$block) {
            // 替换块内容
            if (!empty($block['innerHTML'])) {
                $block['innerHTML'] = str_ireplace($search, $replace, $block['innerHTML']);
            }
            
            // 替换块属性
            if (!empty($block['attrs'])) {
                foreach ($block['attrs'] as &$attr_value) {
                    if (is_string($attr_value)) {
                        $attr_value = str_ireplace($search, $replace, $attr_value);
                    }
                }
            }
            
            // 递归处理嵌套块
            if (!empty($block['innerBlocks'])) {
                $block['innerBlocks'] = $this->replace_in_blocks_recursive($block['innerBlocks'], $search, $replace);
            }
        }
        
        return $blocks;
    }
    
    private function replace_in_custom_fields($search, $replace) {
        global $wpdb;
        
        // 替换ACF和其他自定义字段
        $custom_field_patterns = array(
            'field_%',  // ACF字段
            '_field_%', // ACF字段引用
            'custom_%', // 自定义字段
            'meta_%',   // Meta字段
        );
        
        foreach ($custom_field_patterns as $pattern) {
            $wpdb->query($wpdb->prepare(
                "UPDATE {$wpdb->postmeta} 
                 SET meta_value = REPLACE(meta_value, %s, %s) 
                 WHERE meta_key LIKE %s 
                 AND meta_value LIKE %s",
                $search, $replace, $pattern, '%' . $wpdb->esc_like($search) . '%'
            ));
        }
    }
    
    private function replace_in_posts($search, $replace) {
        global $wpdb;
        
        // 大小写不敏感替换
        $wpdb->query($wpdb->prepare(
            "UPDATE {$wpdb->posts} 
             SET post_content = REPLACE(post_content, %s, %s) 
             WHERE post_type IN ('page', 'post') 
             AND post_status = 'publish'
             AND post_content LIKE %s",
            $search, $replace, '%' . $wpdb->esc_like($search) . '%'
        ));
    }
    
    private function replace_in_post_titles($search, $replace) {
        global $wpdb;
        
        $wpdb->query($wpdb->prepare(
            "UPDATE {$wpdb->posts} 
             SET post_title = REPLACE(post_title, %s, %s) 
             WHERE post_type IN ('page', 'post') 
             AND post_status = 'publish'
             AND post_title LIKE %s",
            $search, $replace, '%' . $wpdb->esc_like($search) . '%'
        ));
    }
    
    private function replace_in_elementor_data($search, $replace) {
        global $wpdb;
        
        $wpdb->query($wpdb->prepare(
            "UPDATE {$wpdb->postmeta} 
             SET meta_value = REPLACE(meta_value, %s, %s) 
             WHERE meta_key = '_elementor_data'
             AND meta_value LIKE %s",
            $search, $replace, '%' . $wpdb->esc_like($search) . '%'
        ));
    }
    
    private function replace_in_post_meta($search, $replace) {
        global $wpdb;
        
        $wpdb->query($wpdb->prepare(
            "UPDATE {$wpdb->postmeta} 
             SET meta_value = REPLACE(meta_value, %s, %s) 
             WHERE (meta_key LIKE '%content%' 
                OR meta_key LIKE '%text%'
                OR meta_key LIKE '%description%'
                OR meta_key LIKE '%title%')
             AND meta_value LIKE %s",
            $search, $replace, '%' . $wpdb->esc_like($search) . '%'
        ));
    }
    
    private function replace_in_options($search, $replace) {
        global $wpdb;
        
        $wpdb->query($wpdb->prepare(
            "UPDATE {$wpdb->options} 
             SET option_value = REPLACE(option_value, %s, %s) 
             WHERE (option_name LIKE 'theme_mods_%'
                OR option_name LIKE 'astra_%'
                OR option_name LIKE 'custom_%'
                OR option_name LIKE '%customizer%')
             AND option_value LIKE %s",
            $search, $replace, '%' . $wpdb->esc_like($search) . '%'
        ));
    }
    
    private function replace_in_menu_items($search, $replace) {
        global $wpdb;
        
        $wpdb->query($wpdb->prepare(
            "UPDATE {$wpdb->posts} 
             SET post_title = REPLACE(post_title, %s, %s) 
             WHERE post_type = 'nav_menu_item'
             AND post_title LIKE %s",
            $search, $replace, '%' . $wpdb->esc_like($search) . '%'
        ));
    }
    
    private function clear_all_caches() {
        // WordPress对象缓存
        if (function_exists('wp_cache_flush')) {
            wp_cache_flush();
        }
        
        // Elementor缓存
        if (class_exists('\\Elementor\\Plugin')) {
            \Elementor\Plugin::$instance->files_manager->clear_cache();
        }
        
        // 常见缓存插件
        if (function_exists('rocket_clean_domain')) {
            rocket_clean_domain();
        }
        
        if (function_exists('w3tc_flush_all')) {
            w3tc_flush_all();
        }
        
        if (function_exists('wp_cache_clear_cache')) {
            wp_cache_clear_cache();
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
    
    public function preview_content_changes($company_info) {
        try {
            // 生成内容预览
            $generated_content = $this->generate_website_content($company_info);
            
            if (!$generated_content || isset($generated_content['error'])) {
                return array('error' => $generated_content['error'] ?? '内容生成失败');
            }
            
            // 全面检测占位符内容
            $detected_placeholders = $this->find_placeholder_content();
            $replacement_mappings = $this->build_replacement_mappings($generated_content, $company_info, $detected_placeholders);
            
            // 详细分析将要替换的内容
            $analysis_results = $this->analyze_replacement_impact($detected_placeholders, $replacement_mappings);
            
            return array(
                'success' => true,
                'preview' => array(
                    'site_title' => $company_info['title'],
                    'site_tagline' => $company_info['description'],
                    'generated_content' => $generated_content,
                    'detected_placeholders' => $detected_placeholders,
                    'replacement_details' => $analysis_results['replacement_details'],
                    'affected_pages' => $analysis_results['affected_pages'],
                    'replacement_summary' => $analysis_results['summary']
                ),
                'changes_count' => $analysis_results['total_changes']
            );
            
        } catch (Exception $e) {
            error_log('ATR Preview Error: ' . $e->getMessage());
            return array('error' => 'PHP错误: ' . $e->getMessage());
        }
    }
    
    private function analyze_replacement_impact($placeholders, $replacements) {
        global $wpdb;
        
        $analysis = array(
            'total_changes' => 0,
            'affected_pages' => array(),
            'replacement_details' => array(),
            'summary' => array(
                'posts_affected' => 0,
                'gutenberg_blocks' => 0,
                'meta_fields' => 0,
                'theme_options' => 0,
                'menu_items' => 0
            )
        );
        
        // 统计各类型的占位符
        foreach ($placeholders as $placeholder) {
            switch ($placeholder['type']) {
                case 'post_content':
                    $analysis['summary']['posts_affected']++;
                    
                    // 添加到受影响页面列表
                    if (!isset($analysis['affected_pages'][$placeholder['id']])) {
                        $analysis['affected_pages'][$placeholder['id']] = array(
                            'title' => $placeholder['title'],
                            'type' => $placeholder['post_type'] ?? 'page',
                            'placeholders_found' => array()
                        );
                    }
                    
                    $analysis['affected_pages'][$placeholder['id']]['placeholders_found'][] = array(
                        'pattern' => $placeholder['pattern_found'] ?? '未知',
                        'preview' => $this->get_content_preview($placeholder['content'])
                    );
                    break;
                    
                case 'gutenberg_block':
                    $analysis['summary']['gutenberg_blocks']++;
                    break;
                    
                case 'post_meta':
                    $analysis['summary']['meta_fields']++;
                    break;
                    
                case 'theme_option':
                    $analysis['summary']['theme_options']++;
                    break;
                    
                case 'menu_item':
                    $analysis['summary']['menu_items']++;
                    break;
            }
            
            $analysis['total_changes']++;
        }
        
        // 构建详细的替换说明
        foreach ($replacements as $search => $replace) {
            if (!empty($replace)) {
                // 检查这个替换会影响多少处内容
                $affected_count = $this->count_affected_content($search);
                
                if ($affected_count > 0) {
                    $analysis['replacement_details'][] = array(
                        'search_text' => $search,
                        'replace_text' => $this->truncate_text($replace, 100),
                        'affected_count' => $affected_count,
                        'replacement_type' => $this->get_replacement_type($search, $replace)
                    );
                }
            }
        }
        
        return $analysis;
    }
    
    private function get_content_preview($content, $length = 150) {
        $preview = strip_tags($content);
        return $this->truncate_text($preview, $length);
    }
    
    private function truncate_text($text, $length) {
        return strlen($text) > $length ? substr($text, 0, $length) . '...' : $text;
    }
    
    private function count_affected_content($search_text) {
        global $wpdb;
        
        $count = 0;
        
        // 统计页面内容
        $count += $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->posts} 
             WHERE post_type IN ('page', 'post') 
             AND post_status = 'publish' 
             AND (post_content LIKE %s OR post_title LIKE %s)",
            '%' . $wpdb->esc_like($search_text) . '%',
            '%' . $wpdb->esc_like($search_text) . '%'
        ));
        
        // 统计Meta字段
        $count += $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->postmeta} 
             WHERE meta_value LIKE %s",
            '%' . $wpdb->esc_like($search_text) . '%'
        ));
        
        // 统计主题选项
        $count += $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->options} 
             WHERE option_value LIKE %s",
            '%' . $wpdb->esc_like($search_text) . '%'
        ));
        
        return $count;
    }
    
    private function get_replacement_type($search, $replace) {
        // 判断替换类型
        if (strpos(strtolower($search), 'company') !== false || strpos(strtolower($search), 'business') !== false) {
            return '公司名称';
        } elseif (strpos($search, '@') !== false) {
            return '邮箱地址';
        } elseif (preg_match('/\d{3}/', $search)) {
            return '电话号码';
        } elseif (strpos(strtolower($search), 'lorem') !== false) {
            return 'Lorem Ipsum文本';
        } elseif (strpos(strtolower($search), 'about') !== false) {
            return '关于我们内容';
        } elseif (strpos(strtolower($search), 'service') !== false) {
            return '服务介绍';
        } elseif (strpos(strtolower($search), 'contact') !== false) {
            return '联系信息';
        } else {
            return '通用内容';
        }
    }
    
    private function is_template_content($content) {
        // 检查是否是模板占位符内容
        $template_indicators = array(
            'Lorem ipsum',
            'Sample text',
            'Placeholder',
            'Your content here',
            'Add your text',
            'Enter your content',
            'Replace this text',
            'Template content',
            'Demo content'
        );
        
        $content_lower = strtolower($content);
        foreach ($template_indicators as $indicator) {
            if (strpos($content_lower, strtolower($indicator)) !== false) {
                return true;
            }
        }
        
        return false;
    }
    
    private function replace_template_blocks($content, $replacement) {
        // 智能替换整个模板块
        // 识别段落和块级元素中的模板内容
        
        // 替换整个段落如果它主要是模板内容
        $paragraphs = explode('</p>', $content);
        $updated_paragraphs = array();
        
        foreach ($paragraphs as $paragraph) {
            if (strpos($paragraph, '<p') !== false || strpos($paragraph, '<div') !== false) {
                $text_content = strip_tags($paragraph);
                $text_content = trim($text_content);
                
                // 如果段落主要是占位符内容，则完全替换
                if ($this->is_mostly_placeholder($text_content)) {
                    // 保持HTML结构，但替换内容
                    if (preg_match('/^(.+>)(.+)$/', $paragraph, $matches)) {
                        $paragraph = $matches[1] . $replacement . (strpos($paragraph, '</p>') === false ? '</p>' : '');
                    } else {
                        $paragraph = '<p>' . $replacement . '</p>';
                    }
                }
            }
            $updated_paragraphs[] = $paragraph;
        }
        
        return implode('</p>', $updated_paragraphs);
    }
    
    private function is_mostly_placeholder($text) {
        // 检查文本是否主要由占位符组成
        $placeholder_words = array('lorem', 'ipsum', 'sample', 'placeholder', 'demo', 'test', 'example', 'dummy');
        $words = str_word_count($text, 1);
        $total_words = count($words);
        
        if ($total_words === 0) return false;
        
        $placeholder_count = 0;
        foreach ($words as $word) {
            if (in_array(strtolower($word), $placeholder_words)) {
                $placeholder_count++;
            }
        }
        
        // 如果超过30%的词是占位符，认为是模板内容
        return ($placeholder_count / $total_words) > 0.3;
    }
    
    private function ensure_unique_content($content, $used_content) {
        // 确保内容唯一性，避免重复
        $original_content = $content;
        $counter = 0;
        
        while (in_array($content, $used_content) && $counter < 5) {
            $counter++;
            // 为重复内容添加变化
            $content = $this->create_content_variation($original_content, $counter);
        }
        
        return $content;
    }
    
    private function create_content_variation($content, $variation_number) {
        // 为内容创建细微变化以避免重复
        $variations = array(
            1 => array(
                '我们' => '我们公司',
                '提供' => '专业提供',
                '服务' => '优质服务',
                '客户' => '尊贵客户'
            ),
            2 => array(
                '专业' => '资深专业',
                '团队' => '精英团队',
                '经验' => '丰富经验',
                '质量' => '卓越质量'
            ),
            3 => array(
                '致力于' => '专注于',
                '确保' => '保证',
                '满意' => '满意度',
                '合作' => '深度合作'
            ),
            4 => array(
                '解决方案' => '完整解决方案',
                '需求' => '实际需求',
                '创新' => '持续创新',
                '发展' => '快速发展'
            )
        );
        
        if (isset($variations[$variation_number])) {
            $replacements = $variations[$variation_number];
            foreach ($replacements as $search => $replace) {
                $content = str_replace($search, $replace, $content);
            }
        }
        
        return $content;
    }
    
    private function post_process_content() {
        global $wpdb;
        
        // 后处理：优化内容结构和标题层级
        $posts = $wpdb->get_results(
            "SELECT ID, post_content, post_title 
             FROM {$wpdb->posts} 
             WHERE post_type IN ('page', 'post') 
             AND post_status = 'publish'"
        );
        
        foreach ($posts as $post) {
            $updated_content = $this->optimize_heading_structure($post->post_content);
            
            if ($updated_content !== $post->post_content) {
                $wpdb->update(
                    $wpdb->posts,
                    array('post_content' => $updated_content),
                    array('ID' => $post->ID),
                    array('%s'),
                    array('%d')
                );
            }
        }
    }
    
    private function optimize_heading_structure($content) {
        // 优化标题层级结构
        // 确保标题按正确层级排列：H1 > H2 > H3 > H4 > H5 > H6
        
        // 移除多余的H1标签（每个页面只应有一个H1）
        $h1_count = substr_count($content, '<h1');
        if ($h1_count > 1) {
            $content = preg_replace('/<h1([^>]*)>/i', '<h2$1>', $content, $h1_count - 1);
            $content = str_replace('</h1>', '</h2>', $content);
        }
        
        // 确保标题有适当的内容
        $content = preg_replace_callback(
            '/<(h[1-6])([^>]*)>(.*?)<\/h[1-6]>/i',
            function($matches) {
                $tag = $matches[1];
                $attrs = $matches[2];
                $text = trim($matches[3]);
                
                // 如果标题为空或只包含占位符，则移除
                if (empty($text) || $this->is_mostly_placeholder($text)) {
                    return '';
                }
                
                return "<{$tag}{$attrs}>{$text}</{$tag}>";
            },
            $content
        );
        
        // 清理连续的空段落
        $content = preg_replace('/<p[^>]*>\s*<\/p>/i', '', $content);
        $content = preg_replace('/(<p[^>]*>\s*<\/p>\s*){2,}/i', '', $content);
        
        return $content;
    }
    
    private function replace_lorem_paragraphs($content, $replacement) {
        // 处理完整的Lorem Ipsum段落
        $lorem_patterns = array(
            // 完整的Lorem Ipsum段落
            '/Lorem ipsum dolor sit amet[^<]*?[.!?]/i',
            '/Lorem ipsum dolor sit amet, consectetur adipiscing elit[^<]*?[.!?]/i',
            '/Lorem ipsum dolor sit amet, consectetur adipiscing elit\. Ut elit tellus[^<]*?[.!?]/i',
            '/Lorem ipsum dolor sit amet, consectetur adipiscing elit, sed do eiusmod tempor[^<]*?[.!?]/i',
            // 以Lorem开头的段落
            '/<p[^>]*>\\s*Lorem ipsum[^<]*?<\/p>/i',
            '/<div[^>]*>\\s*Lorem ipsum[^<]*?<\/div>/i',
            // 单独的Lorem ipsum
            '/\\bLorem ipsum[^.!?]*?[.!?]/i',
            '/\\bLorem ipsum\\b[^<]*/i'
        );
        
        foreach ($lorem_patterns as $pattern) {
            $content = preg_replace($pattern, $replacement, $content);
        }
        
        return $content;
    }
    
    private function clean_mixed_content($content) {
        // 清理混合的中文+英文Lorem Ipsum内容
        
        // 模式1: 中文内容 + dolor sit amet...
        $content = preg_replace('/([一-龯]+[^a-zA-Z]*?)\\s*dolor sit amet[^<]*/u', '$1', $content);
        
        // 模式2: 中文内容 + consectetur adipiscing elit...
        $content = preg_replace('/([一-龯]+[^a-zA-Z]*?)\\s*consectetur adipiscing elit[^<]*/u', '$1', $content);
        
        // 模式3: 中文内容 + sed do eiusmod...
        $content = preg_replace('/([一-龯]+[^a-zA-Z]*?)\\s*sed do eiusmod[^<]*/u', '$1', $content);
        
        // 模式4: 中文内容 + ut labore et dolore...
        $content = preg_replace('/([一-龯]+[^a-zA-Z]*?)\\s*ut labore et dolore[^<]*/u', '$1', $content);
        
        // 模式5: 中文内容 + 任何Lorem Ipsum片段
        $content = preg_replace('/([一-龯]+[^a-zA-Z]*?)\\s*[a-z\\s,]+(?:lorem|ipsum|dolor|sit|amet|consectetur|adipiscing|elit)[^<]*/iu', '$1', $content);
        
        // 清理段落中的混合内容
        $content = preg_replace_callback(
            '/<(p|div)([^>]*)>(.*?)<\\/\\1>/is',
            function($matches) {
                $tag = $matches[1];
                $attrs = $matches[2];
                $text = $matches[3];
                
                // 如果包含中文和Lorem Ipsum，只保留中文部分
                if (preg_match('/[一-龯]/u', $text) && preg_match('/lorem|ipsum|dolor|consectetur/i', $text)) {
                    // 提取中文部分
                    if (preg_match('/^([一-龯][^a-zA-Z]*?)[a-z\\s,]+/u', $text, $chinese_match)) {
                        $text = trim($chinese_match[1]);
                    } else {
                        // 如果无法提取，移除英文部分
                        $text = preg_replace('/[a-z\\s,]+(?:lorem|ipsum|dolor|sit|amet|consectetur|adipiscing|elit)[^<]*/i', '', $text);
                        $text = trim($text);
                    }
                }
                
                return "<{$tag}{$attrs}>{$text}</{$tag}>";
            },
            $content
        );
        
        // 清理空的或只包含标点的段落
        $content = preg_replace('/<(p|div)[^>]*>\\s*[^一-龯a-zA-Z0-9]*\\s*<\\/\\1>/u', '', $content);
        
        return $content;
    }
    
    private function clean_existing_mixed_content() {
        global $wpdb;
        
        // 清理所有现有页面中的混合内容
        $posts = $wpdb->get_results(
            "SELECT ID, post_content 
             FROM {$wpdb->posts} 
             WHERE post_type IN ('page', 'post') 
             AND post_status = 'publish'
             AND (post_content LIKE '%dolor sit amet%' OR post_content LIKE '%consectetur adipiscing%')"
        );
        
        foreach ($posts as $post) {
            $cleaned_content = $this->clean_mixed_content($post->post_content);
            
            if ($cleaned_content !== $post->post_content) {
                $wpdb->update(
                    $wpdb->posts,
                    array('post_content' => $cleaned_content),
                    array('ID' => $post->ID),
                    array('%s'),
                    array('%d')
                );
            }
        }
        
        // 清理Elementor数据中的混合内容
        $elementor_meta = $wpdb->get_results(
            "SELECT post_id, meta_value 
             FROM {$wpdb->postmeta} 
             WHERE meta_key = '_elementor_data'
             AND (meta_value LIKE '%dolor sit amet%' OR meta_value LIKE '%consectetur adipiscing%')"
        );
        
        foreach ($elementor_meta as $meta) {
            $cleaned_meta = $this->clean_mixed_content($meta->meta_value);
            
            if ($cleaned_meta !== $meta->meta_value) {
                $wpdb->update(
                    $wpdb->postmeta,
                    array('meta_value' => $cleaned_meta),
                    array(
                        'post_id' => $meta->post_id,
                        'meta_key' => '_elementor_data'
                    ),
                    array('%s'),
                    array('%d', '%s')
                );
            }
        }
    }
}