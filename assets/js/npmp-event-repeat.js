/* global jQuery, npmpEventRepeat */
/**
 * The event editor's Repeat box: labels that follow the start date, the add
 * and Trash buttons, and a fresh box after each block editor save.
 */
jQuery(function ($) {
    var cfg = window.npmpEventRepeat || {};
    var words = cfg.words || {};
    var $box = $('.npmp-repeat');
    var $message = $('.npmp-repeat-message');
    if (!$box.length) {
        return;
    }

    // "Monthly, first Monday", from the start date in the form.
    function relabel() {
        var parts = /^(\d{4})-(\d{2})-(\d{2})$/.exec($('#npmp_event_start_date').val() || '');
        var $select = $box.find('#npmp-repeat-freq');
        if (!$select.length) {
            return;
        }
        var text = { monthly_date: words.monthly_date, monthly_weekday: words.monthly_weekday, monthly_last: words.monthly_last };
        var inLastWeek = false;
        if (parts) {
            var year = Number(parts[1]);
            var month = Number(parts[2]);
            var day = Number(parts[3]);
            var weekday = cfg.weekdays[new Date(Date.UTC(year, month - 1, day)).getUTCDay()];
            inLastWeek = day > new Date(Date.UTC(year, month, 0)).getUTCDate() - 7;
            text.monthly_date = words.date.replace('%d', day);
            text.monthly_weekday = words.nth[Math.floor((day - 1) / 7)].replace('%s', weekday);
            text.monthly_last = words.last.replace('%s', weekday);
        }
        $.each(text, function (value, label) {
            $select.find('option[value="' + value + '"]').text(label);
        });
        $select.find('option[value="monthly_last"]').prop('hidden', !inLastWeek).prop('disabled', !inLastWeek);
        if (!inLastWeek && ($select.val() === 'monthly_last' || $select.val() === null)) {
            $select.val('monthly_weekday');
        }
        $box.find('.npmp-repeat-more').prop('hidden', !$select.val());
    }
    $(document).on('input change', '#npmp_event_start_date, #npmp-repeat-freq', relabel);

    // Typing in a field picks its "Ends" choice.
    $box.on('input change', '#npmp-repeat-count', function () {
        $box.find('#npmp-repeat-ends-count').prop('checked', true);
    });
    $box.on('input change', '#npmp-repeat-until', function () {
        if ($(this).val()) {
            $box.find('#npmp-repeat-ends-until').prop('checked', true);
        }
    });

    function ask(op, extra) {
        return $.post(cfg.ajaxUrl, $.extend({
            action: 'npmp_event_repeat',
            op: op,
            event_id: $box.attr('data-event'),
            nonce: $box.attr('data-nonce')
        }, extra || {})).done(function (res) {
            var data = (res && res.data) || {};
            if (res && res.success && typeof data.html === 'string') {
                $box.html(data.html);
                relabel();
            }
            if (op !== 'status') {
                $message.text(data.message || cfg.failed || '');
            }
        });
    }

    $box.on('click', '.npmp-repeat-op', function () {
        var $button = $(this);
        var question = $button.attr('data-confirm');
        if (question && !window.confirm(question)) {
            return;
        }
        $box.find('.npmp-repeat-op').prop('disabled', true);
        $message.text(cfg.working || '');
        ask($button.attr('data-op'), { count: $box.find('#npmp-repeat-add').val() || '' }).fail(function () {
            $message.text(cfg.failed || '');
        }).always(function () {
            $box.find('.npmp-repeat-op').prop('disabled', false);
        });
    });

    // The block editor saves without reloading the page. Once it finishes
    // the boxes, show the dates the save made.
    var data = window.wp && window.wp.data;
    if (data && typeof data.subscribe === 'function') {
        var wasSaving = false;
        data.subscribe(function () {
            var editPost = data.select('core/edit-post');
            var saving = !!(editPost && typeof editPost.isSavingMetaBoxes === 'function' && editPost.isSavingMetaBoxes());
            if (wasSaving && !saving) {
                $message.text('');
                ask('status');
            }
            wasSaving = saving;
        });
    }
    relabel();
});
