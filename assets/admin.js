jQuery(document).ready(function($) {
    'use strict';
    
    // DOM 元素
    const $companyForm = $('#atr-company-form');
    const $previewBtn = $('#atr-preview-btn');
    const $replaceBtn = $('#atr-replace-btn');
    const $previewSection = $('#atr-preview-section');
    const $previewContent = $('#atr-preview-content');
    const $progress = $('#atr-progress');
    const $progressFill = $('.atr-progress-fill');
    const $progressText = $('.atr-progress-text');
    
    // 表单验证
    function validateForm() {
        const requiredFields = ['company_title', 'brand_name', 'company_description', 'contact_info'];
        let isValid = true;
        
        requiredFields.forEach(function(fieldId) {
            const $field = $('#' + fieldId);
            const value = $field.val().trim();
            
            if (!value) {
                $field.addClass('error');
                isValid = false;
            } else {
                $field.removeClass('error');
            }
        });
        
        return isValid;
    }
    
    // 获取表单数据
    function getFormData() {
        return {
            company_title: $('#company_title').val().trim(),
            brand_name: $('#brand_name').val().trim(),
            company_description: $('#company_description').val().trim(),
            contact_info: $('#contact_info').val().trim()
        };
    }
    
    // 预览更改
    $previewBtn.on('click', function() {
        if (!validateForm()) {
            showNotification('请填写所有必填字段', 'error');
            return;
        }
        
        const formData = getFormData();
        
        showProgress('正在生成预览内容...');
        
        $.ajax({
            url: atr_ajax.ajax_url,
            type: 'POST',
            data: {
                action: 'atr_preview_changes',
                nonce: atr_ajax.nonce,
                ...formData
            },
            timeout: 60000,
            success: function(response) {
                hideProgress();
                
                if (response.success) {
                    displayPreview(response.data);
                    $replaceBtn.prop('disabled', false);
                    showNotification('预览生成成功！', 'success');
                } else {
                    showNotification('预览生成失败：' + (response.data.message || '未知错误'), 'error');
                }
            },
            error: function(xhr, status, error) {
                hideProgress();
                console.log('AJAX Error Details:', {
                    status: status,
                    error: error,
                    responseText: xhr.responseText,
                    statusCode: xhr.status
                });
                
                if (status === 'timeout') {
                    showNotification('预览生成超时，请稍后重试', 'error');
                } else if (xhr.status === 0) {
                    showNotification('网络连接失败，请检查网络连接', 'error');
                } else if (xhr.status === 500) {
                    showNotification('服务器内部错误（500），请检查PHP错误日志', 'error');
                } else if (xhr.status === 403) {
                    showNotification('权限不足（403），请重新登录WordPress后台', 'error');
                } else {
                    showNotification('网络错误 (' + xhr.status + ')：' + error, 'error');
                }
            }
        });
    });
    
    // 执行替换
    $replaceBtn.on('click', function() {
        if (!validateForm()) {
            showNotification('请填写所有必填字段', 'error');
            return;
        }
        
        if (!confirm('确定要执行内容替换吗？这将修改您的网站内容。\n\n建议在执行前先备份您的网站。')) {
            return;
        }
        
        const formData = getFormData();
        
        showProgress('正在替换内容，请稍候...', true);
        $replaceBtn.prop('disabled', true);
        
        $.ajax({
            url: atr_ajax.ajax_url,
            type: 'POST',
            data: {
                action: 'atr_replace_content',
                nonce: atr_ajax.nonce,
                ...formData
            },
            timeout: 120000, // 2分钟
            success: function(response) {
                hideProgress();
                
                if (response.success) {
                    showSuccessDialog('内容替换成功！您的网站内容已更新。');
                    $previewSection.hide();
                    $replaceBtn.prop('disabled', true);
                    
                    // 显示查看网站按钮
                    showViewSiteOption();
                } else {
                    showNotification('内容替换失败：' + (response.data.message || '未知错误'), 'error');
                    $replaceBtn.prop('disabled', false);
                }
            },
            error: function(xhr, status, error) {
                hideProgress();
                $replaceBtn.prop('disabled', false);
                
                if (status === 'timeout') {
                    showNotification('替换操作超时，请检查结果或稍后重试', 'error');
                } else {
                    showNotification('网络错误：' + error, 'error');
                }
            }
        });
    });
    
    // 显示预览内容
    function displayPreview(data) {
        if (data.error) {
            $previewContent.html('<div class="error">预览生成失败：' + data.error + '</div>');
            $previewSection.show();
            return;
        }
        
        let previewHtml = '<div class="atr-preview-summary">';
        previewHtml += '<h3>🔍 检测结果摘要</h3>';
        previewHtml += '<p>检测到 <strong>' + (data.changes_count || 0) + '</strong> 处需要替换的内容</p>';
        
        // 显示检测统计
        if (data.preview && data.preview.replacement_summary) {
            const summary = data.preview.replacement_summary;
            previewHtml += '<div class="detection-stats">';
            previewHtml += '<div class="stat-item"><span class="stat-number">' + (summary.posts_affected || 0) + '</span><span class="stat-label">受影响页面</span></div>';
            previewHtml += '<div class="stat-item"><span class="stat-number">' + (summary.gutenberg_blocks || 0) + '</span><span class="stat-label">Gutenberg块</span></div>';
            previewHtml += '<div class="stat-item"><span class="stat-number">' + (summary.meta_fields || 0) + '</span><span class="stat-label">Meta字段</span></div>';
            previewHtml += '<div class="stat-item"><span class="stat-number">' + (summary.theme_options || 0) + '</span><span class="stat-label">主题选项</span></div>';
            previewHtml += '</div>';
        }
        previewHtml += '</div>';
        
        if (data.preview) {
            // 网站信息预览
            if (data.preview.site_title) {
                previewHtml += '<div class="atr-preview-item">';
                previewHtml += '<h4>🏢 网站标题</h4>';
                previewHtml += '<div class="preview-content">' + escapeHtml(data.preview.site_title) + '</div>';
                previewHtml += '</div>';
            }
            
            if (data.preview.site_tagline) {
                previewHtml += '<div class="atr-preview-item">';
                previewHtml += '<h4>📝 网站标语</h4>';
                previewHtml += '<div class="preview-content">' + escapeHtml(data.preview.site_tagline) + '</div>';
                previewHtml += '</div>';
            }
            
            // 显示受影响的页面
            if (data.preview.affected_pages) {
                previewHtml += '<div class="atr-preview-item">';
                previewHtml += '<h4>📄 受影响的页面</h4>';
                previewHtml += '<div class="preview-content">';
                
                const pages = Object.values(data.preview.affected_pages);
                if (pages.length > 0) {
                    previewHtml += '<div class="affected-pages-list">';
                    pages.forEach(function(page) {
                        previewHtml += '<div class="affected-page">';
                        previewHtml += '<strong>' + escapeHtml(page.title) + '</strong> (' + page.type + ')';
                        if (page.placeholders_found && page.placeholders_found.length > 0) {
                            previewHtml += '<ul class="placeholder-list">';
                            page.placeholders_found.forEach(function(placeholder) {
                                previewHtml += '<li>发现占位符: <code>' + escapeHtml(placeholder.pattern) + '</code>';
                                if (placeholder.preview) {
                                    previewHtml += '<br><small>' + escapeHtml(placeholder.preview) + '</small>';
                                }
                                previewHtml += '</li>';
                            });
                            previewHtml += '</ul>';
                        }
                        previewHtml += '</div>';
                    });
                    previewHtml += '</div>';
                } else {
                    previewHtml += '<p>没有检测到受影响的页面</p>';
                }
                
                previewHtml += '</div>';
                previewHtml += '</div>';
            }
            
            // 显示替换详情
            if (data.preview.replacement_details && data.preview.replacement_details.length > 0) {
                previewHtml += '<div class="atr-preview-item">';
                previewHtml += '<h4>🔄 替换详情</h4>';
                previewHtml += '<div class="preview-content">';
                previewHtml += '<div class="replacement-details">';
                
                data.preview.replacement_details.forEach(function(detail) {
                    previewHtml += '<div class="replacement-detail-item">';
                    previewHtml += '<div class="replacement-header">';
                    previewHtml += '<span class="replacement-type">' + escapeHtml(detail.replacement_type || '通用内容') + '</span>';
                    previewHtml += '<span class="affected-count">影响 ' + (detail.affected_count || 0) + ' 处</span>';
                    previewHtml += '</div>';
                    previewHtml += '<div class="replacement-content">';
                    previewHtml += '<div class="search-text"><strong>查找:</strong> <code>' + escapeHtml(detail.search_text) + '</code></div>';
                    previewHtml += '<div class="replace-text"><strong>替换为:</strong> ' + escapeHtml(detail.replace_text) + '</div>';
                    previewHtml += '</div>';
                    previewHtml += '</div>';
                });
                
                previewHtml += '</div>';
                previewHtml += '</div>';
                previewHtml += '</div>';
            }
            
            // 生成的内容预览
            if (data.preview.generated_content) {
                previewHtml += '<div class="atr-preview-item">';
                previewHtml += '<h4>AI生成的网站内容预览</h4>';
                previewHtml += '<div class="preview-content">';
                
                var content = data.preview.generated_content;
                
                // 显示所有生成的内容预览
                const contentSections = [
                    {key: 'main_title', label: '主标题'},
                    {key: 'sub_title', label: '副标题'},
                    {key: 'short_intro', label: '短介绍'},
                    {key: 'home_hero', label: '首页欢迎'},
                    {key: 'home_intro', label: '首页介绍'},
                    {key: 'about_content', label: '关于我们'},
                    {key: 'services_content', label: '服务特色'},
                    {key: 'product_advantages', label: '产品优势'},
                    {key: 'team_intro', label: '专业团队'},
                    {key: 'contact_intro', label: '联系邀请'},
                    {key: 'seo_description', label: 'SEO描述'},
                    {key: 'business_scope', label: '业务范围'}
                ];
                
                contentSections.forEach(function(section) {
                    if (content[section.key]) {
                        previewHtml += '<div class="content-preview-section">';
                        previewHtml += '<h5>' + section.label + '</h5>';
                        
                        // 根据内容长度决定是否截断
                        var sectionContent = content[section.key];
                        if (sectionContent.length > 150) {
                            previewHtml += '<p class="content-preview">' + escapeHtml(sectionContent.substring(0, 150)) + '...</p>';
                        } else {
                            previewHtml += '<p class="content-preview">' + escapeHtml(sectionContent) + '</p>';
                        }
                        
                        previewHtml += '</div>';
                    }
                });
                
                previewHtml += '</div>';
                previewHtml += '</div>';
            }
            
            // 替换统计
            if (data.preview.placeholder_count !== undefined) {
                previewHtml += '<div class="atr-preview-item">';
                previewHtml += '<h4>替换统计</h4>';
                previewHtml += '<div class="preview-content">';
                previewHtml += '<p><strong>检测到 ' + data.preview.placeholder_count + ' 处占位符文本将被替换</strong></p>';
                previewHtml += '<p>包括：网站标题、网站描述、页面内容、Elementor数据等</p>';
                previewHtml += '</div>';
                previewHtml += '</div>';
            }
        }
        
        $previewContent.html(previewHtml);
        $previewSection.show();
        
        // 滚动到预览区域
        $('html, body').animate({
            scrollTop: $previewSection.offset().top - 50
        }, 500);
    }
    
    // 显示进度
    function showProgress(message, withAnimation = false) {
        $progressText.text(message);
        $progress.show();
        
        if (withAnimation) {
            animateProgress();
        }
    }
    
    // 隐藏进度
    function hideProgress() {
        $progress.hide();
        $progressFill.css('width', '0%');
    }
    
    // 进度动画
    function animateProgress() {
        $progressFill.css('width', '0%');
        $progressFill.animate({width: '90%'}, 2000, 'linear');
    }
    
    // 显示成功对话框
    function showSuccessDialog(message) {
        const dialogHtml = `
            <div class="atr-success-dialog">
                <div class="atr-dialog-content">
                    <div class="atr-dialog-icon">✅</div>
                    <h3>操作成功</h3>
                    <p>${message}</p>
                    <div class="atr-dialog-actions">
                        <button id="atr-view-site" class="button button-primary">查看网站</button>
                        <button id="atr-close-dialog" class="button">关闭</button>
                    </div>
                </div>
            </div>
        `;
        
        $('body').append(dialogHtml);
        
        // 绑定事件
        $('#atr-view-site').on('click', function() {
            window.open(atr_ajax.site_url || '/', '_blank');
        });
        
        $('#atr-close-dialog').on('click', function() {
            $('.atr-success-dialog').remove();
        });
        
        // 点击背景关闭
        $('.atr-success-dialog').on('click', function(e) {
            if (e.target === this) {
                $(this).remove();
            }
        });
    }
    
    // 显示查看网站选项
    function showViewSiteOption() {
        const $actions = $('.atr-actions');
        if ($actions.find('.atr-view-site-btn').length === 0) {
            const viewSiteBtn = '<button type="button" class="button atr-view-site-btn" style="margin-left: 10px;">查看网站效果</button>';
            $actions.append(viewSiteBtn);
            
            $('.atr-view-site-btn').on('click', function() {
                window.open('/', '_blank');
            });
        }
    }
    
    // 显示通知
    function showNotification(message, type = 'info') {
        const $notification = $(`<div class="atr-notification atr-notification-${type}">${message}</div>`);
        $('body').append($notification);
        
        setTimeout(function() {
            $notification.addClass('show');
        }, 100);
        
        setTimeout(function() {
            $notification.removeClass('show');
            setTimeout(function() {
                $notification.remove();
            }, 300);
        }, 5000);
    }
    
    // 工具函数
    function escapeHtml(text) {
        const div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
    }
    
    function stripHtml(html) {
        const div = document.createElement('div');
        div.innerHTML = html;
        return div.textContent || div.innerText || '';
    }
    
    function truncateText(text, length) {
        return text.length > length ? text.substring(0, length) + '...' : text;
    }
    
    // 表单字段实时验证
    $companyForm.find('input[required], textarea[required]').on('blur', function() {
        const $field = $(this);
        if (!$field.val().trim()) {
            $field.addClass('error');
        } else {
            $field.removeClass('error');
        }
    });
    
    // 移除错误状态当用户开始输入
    $companyForm.find('input, textarea').on('input', function() {
        $(this).removeClass('error');
    });
    
    // 表单提交防止
    $companyForm.on('submit', function(e) {
        e.preventDefault();
    });
    
    // 自动调整textarea高度
    $companyForm.find('textarea').on('input', function() {
        this.style.height = 'auto';
        this.style.height = (this.scrollHeight) + 'px';
    });
    
    // 初始检查
    function init() {
        // 检查API密钥
        checkApiKeyStatus();
        
        // 检查模板兼容性
        checkTemplateCompatibility();
    }
    
    function checkApiKeyStatus() {
        // 这里可以添加API密钥状态检查
        // 如果未设置API密钥，显示提醒
    }
    
    function checkTemplateCompatibility() {
        // 检查是否检测到兼容的模板
        const $templateInfo = $('.atr-template-info');
        if ($templateInfo.length === 0 || $('.notice-warning').length > 0) {
            $previewBtn.prop('disabled', true);
            $replaceBtn.prop('disabled', true);
            
            const warningHtml = '<div class="atr-compatibility-warning">' +
                '<p><strong>注意：</strong> 请确保已安装Astra主题和Starter Templates，并导入了预制模板。</p>' +
                '</div>';
            $('.atr-main-form').before(warningHtml);
        }
    }
    
    // 启动初始化
    init();
});