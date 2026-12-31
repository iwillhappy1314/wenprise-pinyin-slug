jQuery(document).ready(function($) {
    function wprsPinyinSlugToggleFields() {
        var selectedType = parseInt($('select[name="wprs_pinyin_slug[type]"]').val(), 10);
        var baiduRows = $('input[name="wprs_pinyin_slug[baidu_app_id]"], input[name="wprs_pinyin_slug[baidu_api_key]"]').closest('tr');
        var deepseekRows = $('input[name="wprs_pinyin_slug[deepseek_api_key]"]').closest('tr');

        if (selectedType === 2) {
            baiduRows.show();
            deepseekRows.hide();
        } else if (selectedType === 3) {
            baiduRows.hide();
            deepseekRows.show();
        } else {
            baiduRows.hide();
            deepseekRows.hide();
        }
    }

    wprsPinyinSlugToggleFields();

    $('select[name="wprs_pinyin_slug[type]"]').on('change', function() {
        wprsPinyinSlugToggleFields();
    });
});
