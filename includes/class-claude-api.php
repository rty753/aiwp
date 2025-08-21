<?php
/**
 * Claude API 客户端类
 * 
 * @package AI_Website_Content_Generator
 */

if (!defined('ABSPATH')) {
    exit;
}

class ATR_Claude_API {
    
    private $api_key;
    private $api_url = 'https://api.anthropic.com/v1/messages';
    private $model = 'claude-3-5-sonnet-20241022';
    
    public function __construct() {
        $this->api_key = get_option('atr_claude_api_key', '');
    }
    
    public function send_message($message, $context = '') {
        if (empty($this->api_key)) {
            return array(
                'error' => true,
                'message' => 'Claude API密钥未设置，请在设置页面配置。'
            );
        }
        
        $system_prompt = "你是一个专业的网站内容生成AI助手。你的任务是帮助用户创建完整的网站内容，包括页面内容、SEO信息、菜单结构等。请用中文回复。";
        
        if (!empty($context)) {
            $system_prompt .= "\n\n当前上下文：" . $context;
        }
        
        $data = array(
            'model' => $this->model,
            'max_tokens' => 4000,
            'system' => $system_prompt,
            'messages' => array(
                array(
                    'role' => 'user',
                    'content' => $message
                )
            )
        );
        
        $response = $this->make_request($data);
        
        if (is_wp_error($response)) {
            return array(
                'error' => true,
                'message' => 'API请求失败: ' . $response->get_error_message()
            );
        }
        
        $body = wp_remote_retrieve_body($response);
        $decoded = json_decode($body, true);
        
        if (isset($decoded['error'])) {
            return array(
                'error' => true,
                'message' => 'Claude API错误: ' . $decoded['error']['message']
            );
        }
        
        if (isset($decoded['content'][0]['text'])) {
            return array(
                'error' => false,
                'message' => $decoded['content'][0]['text']
            );
        }
        
        return array(
            'error' => true,
            'message' => '无法解析API响应'
        );
    }
    
    public function generate_template_content($prompt, $preview_only = false) {
        if (empty($this->api_key)) {
            return array(
                'error' => true,
                'message' => 'Claude API密钥未设置，请在设置页面配置。'
            );
        }
        
        $system_prompt = "你是一个专业的网站内容改写专家，专门为Astra主题和Starter Templates生成内容。";
        
        if ($preview_only) {
            $system_prompt .= "这是一个预览请求，请生成简化版本的内容用于预览。";
        }
        
        $system_prompt .= "

请遵循以下规则：
1. 保持HTML结构完整性，不要破坏现有的CSS类名和布局
2. 内容要专业、吸引人，符合目标行业特点
3. 使用中文回复
4. 确保JSON格式正确
5. 联系信息要准确使用用户提供的信息
6. 避免使用占位符文本，生成真实的营销内容";
        
        $data = array(
            'model' => $this->model,
            'max_tokens' => $preview_only ? 2000 : 4000,
            'system' => $system_prompt,
            'messages' => array(
                array(
                    'role' => 'user',
                    'content' => $prompt
                )
            )
        );
        
        $response = $this->make_request($data);
        
        if (is_wp_error($response)) {
            return array(
                'error' => true,
                'message' => 'API请求失败: ' . $response->get_error_message()
            );
        }
        
        $body = wp_remote_retrieve_body($response);
        $decoded = json_decode($body, true);
        
        if (isset($decoded['error'])) {
            return array(
                'error' => true,
                'message' => 'Claude API错误: ' . $decoded['error']['message']
            );
        }
        
        if (isset($decoded['content'][0]['text'])) {
            return array(
                'error' => false,
                'message' => $decoded['content'][0]['text']
            );
        }
        
        return array(
            'error' => true,
            'message' => '无法解析API响应'
        );
    }
    
    private function make_request($data) {
        $headers = array(
            'Content-Type' => 'application/json',
            'x-api-key' => $this->api_key,
            'anthropic-version' => '2023-06-01'
        );
        
        $args = array(
            'method' => 'POST',
            'headers' => $headers,
            'body' => wp_json_encode($data),
            'timeout' => 60,
            'sslverify' => true
        );
        
        return wp_remote_request($this->api_url, $args);
    }
    
    public function test_connection() {
        $test_message = "请回复'连接成功'以确认API连接正常。";
        $response = $this->send_message($test_message);
        
        return !$response['error'] && !empty($response['message']);
    }
    
    public function get_conversation_context($conversation_history) {
        if (empty($conversation_history)) {
            return '';
        }
        
        $context = "对话历史：\n";
        foreach ($conversation_history as $message) {
            $role = $message['role'] === 'user' ? '用户' : '助手';
            $context .= $role . ': ' . $message['content'] . "\n";
        }
        
        return $context;
    }
    
    public function validate_api_key($api_key = null) {
        if ($api_key) {
            $old_key = $this->api_key;
            $this->api_key = $api_key;
        }
        
        $is_valid = $this->test_connection();
        
        if ($api_key) {
            $this->api_key = $old_key;
        }
        
        return $is_valid;
    }
}