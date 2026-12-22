(function () {
    'use strict';

    window.sibaLeads = window.sibaLeads || {
        version: '1.2.0',
        hideLeadFields: window.sibaLeadsHideLeadFields || {}
    };

    var sibaKanbanSearchTimer = null;
    var sibaKanbanLoadToken = 0;
    var sibaKanbanMoveBusy = {};

    window.siba_leads_kanban_sort = function (type) {
        if (typeof kan_ban_sort === 'function') {
            kan_ban_sort(type, siba_leads_kanban);
        }
    };

    window.siba_leads_kanban_search = function () {
        clearTimeout(sibaKanbanSearchTimer);
        sibaKanbanSearchTimer = setTimeout(function () {
            if (typeof siba_leads_kanban === 'function') {
                siba_leads_kanban();
            }
        }, 320);
    };

    window.siba_leads_kanban_filter_changed = function () {
        var $none = $('#siba_leads_tag_none');
        var $tags = $('select[name="siba_leads_tags[]"]');
        if ($none.is(':checked') && $tags.length) {
            if (typeof $tags.selectpicker === 'function') {
                $tags.selectpicker('val', []);
                $tags.selectpicker('refresh');
            } else {
                $tags.val(null);
            }
        }
        if (typeof siba_leads_kanban === 'function') {
            siba_leads_kanban();
        }
    };

    window.siba_leads_urgency_filter = function (urgency) {
        urgency = String(urgency || '');
        var $input = $('#siba_leads_urgency');
        if ($input.length) {
            $input.val(urgency);
        }
        $('.siba-leads-urgency__chip').removeClass('is-active');
        var $chip = $('.siba-leads-urgency__chip[data-urgency="' + urgency + '"]');
        if (!$chip.length) {
            $chip = $('.siba-leads-urgency__chip[data-urgency=""]');
        }
        $chip.addClass('is-active');
        if (typeof siba_leads_kanban === 'function') {
            siba_leads_kanban();
        }
    };

    window.siba_leads_list_filter_changed = function () {
        var $none = $('#siba_leads_tag_none');
        var $tags = $('select[name="siba_leads_tags[]"]');
        if ($none.is(':checked') && $tags.length) {
            if (typeof $tags.selectpicker === 'function') {
                $tags.selectpicker('val', []);
                $tags.selectpicker('refresh');
            } else {
                $tags.val(null);
            }
        }
        if ($.fn.DataTable && $.fn.DataTable.isDataTable('.table-siba-leads')) {
            $('.table-siba-leads').DataTable().ajax.reload();
        }
    };

    window.siba_leads_kanban_update = function (ui, object) {
        if (object !== ui.item.parent()[0]) {
            return;
        }

        var $item = $(ui.item);
        var leadId = String($item.attr('data-lead-id') || '');
        if (!leadId || sibaKanbanMoveBusy[leadId]) {
            return;
        }

        var $newList = $item.parent();
        var newStatus = String($newList.attr('data-lead-status-id') || '');
        var oldStatus = ui.sender
            ? String($(ui.sender).attr('data-lead-status-id') || '')
            : newStatus;
        var $oldList = ui.sender ? $(ui.sender) : $newList;
        var originNext = $item.data('siba-origin-next') || null;
        var data = {
            status: newStatus,
            leadid: leadId,
            order: []
        };

        $.each($newList.children('li.lead-kan-ban'), function (idx, el) {
            var id = $(el).attr('data-lead-id');
            if (id) {
                data.order.push([id, idx + 1]);
            }
        });

        var movedAcross = ui.sender && String(oldStatus) !== String(newStatus);
        if (movedAcross) {
            siba_leads_bump_column_header_count(oldStatus, -1);
            siba_leads_bump_column_header_count(newStatus, 1);
            siba_leads_sync_column_empty_state($oldList.closest('.kan-ban-col'));
            siba_leads_sync_column_empty_state($item.closest('.kan-ban-col'));
        }

        sibaKanbanMoveBusy[leadId] = true;
        $item.addClass('siba-lead-card--saving');

        $.post(admin_url + 'siba_leads/update_lead_status', data)
            .done(function (res) {
                var ok = true;
                if (typeof res === 'string') {
                    try {
                        res = JSON.parse(res);
                    } catch (e) {
                        res = null;
                    }
                }
                if (res && typeof res.success !== 'undefined') {
                    ok = !!res.success;
                }
                if (!ok) {
                    siba_leads_revert_card_move($item, $oldList, originNext, oldStatus, newStatus, movedAcross);
                    if (typeof alert_float === 'function') {
                        alert_float('danger', (res && res.message) || (window.sibaLeadsMoveFailed || 'Move failed'));
                    }
                    return;
                }
                if (typeof update_kan_ban_total_when_moving === 'function') {
                    update_kan_ban_total_when_moving(ui, data.status);
                }
            })
            .fail(function () {
                siba_leads_revert_card_move($item, $oldList, originNext, oldStatus, newStatus, movedAcross);
                if (typeof alert_float === 'function') {
                    alert_float('danger', window.sibaLeadsMoveFailed || 'Move failed');
                }
            })
            .always(function () {
                delete sibaKanbanMoveBusy[leadId];
                $item.removeClass('siba-lead-card--saving');
                $item.removeData('siba-origin-next');
            });
    };

    window.siba_leads_revert_card_move = function ($item, $oldList, originNext, oldStatus, newStatus, movedAcross) {
        if (!$item || !$item.length || !$oldList || !$oldList.length) {
            return;
        }
        if (originNext && originNext.parentNode === $oldList[0]) {
            $(originNext).before($item);
        } else {
            var $util = $oldList.children('.kanban-load-more, .kanban-empty, .siba-kanban-skeleton').first();
            if ($util.length) {
                $util.before($item);
            } else {
                $oldList.append($item);
            }
        }
        $oldList.append($oldList.children('.kanban-load-more, .kanban-empty, .siba-kanban-skeleton').detach());

        if (movedAcross) {
            siba_leads_bump_column_header_count(newStatus, -1);
            siba_leads_bump_column_header_count(oldStatus, 1);
            siba_leads_sync_column_empty_state($oldList.closest('.kan-ban-col'));
            var $newCol = $('.kan-ban-col[data-col-status-id="' + newStatus + '"]');
            siba_leads_sync_column_empty_state($newCol);
        }
    };

    window.siba_leads_sync_column_empty_state = function ($col) {
        if (!$col || !$col.length) {
            return;
        }
        if ($col.attr('data-siba-loaded') !== '1') {
            return;
        }
        var hasCards = $col.find('li.lead-kan-ban').length > 0;
        $col.find('.kanban-empty').toggleClass('hide', hasCards);
        var totalPages = parseInt($col.attr('data-total-pages'), 10) || 0;
        var page = parseInt($col.find('.kanban-load-more a').attr('data-page'), 10) || 1;
        $col.find('.kanban-load-more').toggleClass('hide', !hasCards || totalPages <= 1 || page >= totalPages);
    };

    /**
     * Adjust the "N leads" label in a column heading after drag-drop.
     */
    window.siba_leads_bump_column_header_count = function (statusId, delta) {
        var $col = $('.kan-ban-col[data-col-status-id="' + statusId + '"]');
        if (!$col.length) {
            return;
        }
        var $small = $col.find('.panel-heading small').first();
        if (!$small.length) {
            return;
        }
        var text = $small.text();
        var match = text.match(/(\d+)/);
        if (!match) {
            return;
        }
        var next = Math.max(0, parseInt(match[1], 10) + (parseInt(delta, 10) || 0));
        $small.text(text.replace(match[1], String(next)));
    };

    /**
     * Lazy-load + toggle kanban card expand details.
     */
    window.siba_leads_expand_card = function (leadId) {
        leadId = parseInt(leadId, 10) || 0;
        if (!leadId) {
            return;
        }
        var $panel = $('#kan-ban-expand-' + leadId);
        if (!$panel.length) {
            return;
        }

        var toggle = function () {
            if (typeof slideToggle === 'function') {
                slideToggle('#kan-ban-expand-' + leadId);
            } else {
                $panel.slideToggle(200);
            }
        };

        if ($panel.attr('data-siba-details-loaded') === '1') {
            toggle();
            return;
        }

        if ($panel.data('siba-loading')) {
            return;
        }

        var url = $panel.attr('data-siba-details-url')
            || (admin_url + 'siba_leads/kanban_card_details/' + leadId);

        $panel.data('siba-loading', true);
        $panel.html('<div class="text-center tw-py-3"><i class="fa fa-spinner fa-spin"></i></div>');
        if ($panel.is(':hidden')) {
            toggle();
        }

        $.get(url)
            .done(function (html) {
                $panel.html(html);
                $panel.attr('data-siba-details-loaded', '1');
            })
            .fail(function () {
                $panel.html('<div class="text-danger tw-p-2">!</div>');
            })
            .always(function () {
                $panel.data('siba-loading', false);
            });
    };

    window.siba_leads_init_status_sortable = function () {
        if (!$('#kan-ban').length) {
            return;
        }

        // Keep column flow matched to admin direction (Persian RTL users).
        var rtl = (typeof isRTL !== 'undefined' && (isRTL === true || isRTL === 'true'))
            || document.documentElement.getAttribute('dir') === 'rtl'
            || document.body.classList.contains('rtl');
        $('#kan-ban').css('direction', rtl ? 'rtl' : 'ltr');

        if ($('#kan-ban').data('ui-sortable')) {
            $('#kan-ban').sortable('destroy');
        }

        $('#kan-ban').sortable({
            helper: 'clone',
            item: '.kan-ban-col',
            handle: '.panel-heading .fa-reorder',
            axis: 'x',
            tolerance: 'pointer',
            distance: 6,
            update: function () {
                var data = { order: [] };

                $.each($('.kan-ban-col'), function (idx, el) {
                    data.order.push([$(el).attr('data-col-status-id'), idx + 1]);
                });

                $.post(admin_url + 'siba_leads/update_status_order', data);
            }
        });
    };

    /**
     * Card drag/drop between status columns — smoother than core init_kanban defaults.
     */
    window.siba_leads_init_card_sortable = function () {
        var $lists = $('.siba-leads-kan-ban .leads-status');
        if (!$lists.length) {
            return;
        }

        if ($lists.data('ui-sortable')) {
            $lists.sortable('destroy');
        }

        var $boardScroll = $('#kan-ban-tab');
        var edgePx = 56;
        var scrollStep = 28;

        $lists.sortable({
            connectWith: '.siba-leads-kan-ban .leads-status',
            items: '> li.lead-kan-ban:not(.not-sortable)',
            handle: '.siba-lead-card__drag-handle, .siba-lead-card__body',
            cancel: 'a, button, input, select, textarea, .siba-lead-card__expand, .siba-lead-card__actions, .siba-lead-card__contacts, .siba-lead-card__fail-btn',
            placeholder: 'ui-state-highlight-card siba-kanban-placeholder',
            forcePlaceholderSize: true,
            tolerance: 'pointer',
            distance: 8,
            opacity: 0.96,
            revert: 120,
            cursor: 'grabbing',
            cursorAt: { top: 24, left: 40 },
            appendTo: '#kan-ban-tab',
            helper: function (event, item) {
                var $helper = item.clone();
                $helper.addClass('siba-lead-card--dragging');
                $helper.css({
                    width: item.outerWidth(),
                    maxWidth: item.outerWidth(),
                    zIndex: 10050
                });
                return $helper;
            },
            start: function (event, ui) {
                $('body').addClass('siba-kanban-dragging');
                ui.item.addClass('siba-lead-card--origin');
                ui.item.data('siba-origin-next', ui.item.next()[0] || null);
                ui.placeholder.height(Math.max(72, ui.item.outerHeight()));
                $('.siba-leads-kan-ban .kan-ban-col').addClass('siba-kanban-drop-ready');
            },
            sort: function (event, ui) {
                // Vertical scroll inside the column.
                var scrollContainer = $(ui.placeholder).closest('.kan-ban-content-wrapper')[0];
                if (scrollContainer) {
                    var overflowOffset = $(scrollContainer).offset();
                    if (overflowOffset) {
                        if (overflowOffset.top + scrollContainer.offsetHeight - event.pageY < 40) {
                            scrollContainer.scrollTop += 24;
                        } else if (event.pageY - overflowOffset.top < 40) {
                            scrollContainer.scrollTop -= 24;
                        }
                    }
                }

                // Horizontal board scroll between columns / teams.
                if ($boardScroll.length) {
                    var boardOffset = $boardScroll.offset();
                    var boardWidth = $boardScroll.outerWidth();
                    var rtl = document.documentElement.getAttribute('dir') === 'rtl'
                        || document.body.classList.contains('rtl');
                    var nearStart = event.pageX - boardOffset.left < edgePx;
                    var nearEnd = boardOffset.left + boardWidth - event.pageX < edgePx;
                    if (rtl) {
                        if (nearStart) {
                            $boardScroll.scrollLeft($boardScroll.scrollLeft() + scrollStep);
                        } else if (nearEnd) {
                            $boardScroll.scrollLeft($boardScroll.scrollLeft() - scrollStep);
                        }
                    } else if (nearEnd) {
                        $boardScroll.scrollLeft($boardScroll.scrollLeft() + scrollStep);
                    } else if (nearStart) {
                        $boardScroll.scrollLeft($boardScroll.scrollLeft() - scrollStep);
                    }
                }

                var $overCol = ui.placeholder.closest('.kan-ban-col');
                $('.siba-leads-kan-ban .kan-ban-col').removeClass('siba-kanban-drop-hover');
                if ($overCol.length) {
                    $overCol.addClass('siba-kanban-drop-hover');
                }
            },
            change: function () {
                var $list = $(this);
                $list.append($list.children('.kanban-load-more, .kanban-empty, .siba-kanban-skeleton').detach());
            },
            stop: function (event, ui) {
                $('body').removeClass('siba-kanban-dragging');
                ui.item.removeClass('siba-lead-card--origin');
                $('.siba-leads-kan-ban .kan-ban-col')
                    .removeClass('siba-kanban-drop-ready siba-kanban-drop-hover');
            },
            update: function (event, ui) {
                siba_leads_kanban_update(ui, this);
            }
        });
    };

    window.siba_leads_build_kanban_params = function () {
        var parameters = {};
        var _kanban_param_val;

        $.each($('#kanban-params input'), function () {
            if ($(this).attr('type') == 'checkbox') {
                _kanban_param_val = $(this).prop('checked') === true ? $(this).val() : '';
            } else {
                _kanban_param_val = $(this).val();
            }
            if (_kanban_param_val !== '') {
                parameters[$(this).attr('name')] = _kanban_param_val;
            }
        });

        var search = $('input[name="search"]').val();
        if (typeof search != 'undefined' && search !== '') {
            parameters.search = search;
        }

        if ($('#siba_leads_tag_none').is(':checked')) {
            parameters.tag_none = '1';
        } else {
            var tagVals = $('select[name="siba_leads_tags[]"]').val();
            if (tagVals && tagVals.length) {
                parameters.tags = $.isArray(tagVals) ? tagVals.join(',') : String(tagVals);
            }
        }

        var assignedVal = $('select[name="siba_leads_assigned"]').val();
        if (typeof assignedVal !== 'undefined' && assignedVal !== null && assignedVal !== '') {
            parameters.assigned = String(assignedVal);
        }

        var urgency = $('#siba_leads_urgency').val();
        if (typeof urgency !== 'undefined' && urgency !== '') {
            parameters.urgency = urgency;
        }

        var sort_type = $('input[name="sort_type"]');
        var sort = $('input[name="sort"]').val();
        if (sort_type.length != 0 && sort_type.val() !== '') {
            parameters.sort_by = sort_type.val();
            parameters.sort = sort;
        }

        parameters.kanban = true;
        return parameters;
    };

    window.siba_leads_fill_kanban_column = function (statusId, params, token) {
        var $col = $('.kan-ban-col[data-col-status-id="' + statusId + '"]');
        if (!$col.length) {
            return $.Deferred().resolve().promise();
        }

        var request = $.extend({}, params, {
            status: statusId,
            total_pages: parseInt($col.attr('data-total-pages'), 10) || 0
        });
        var refresh = $col.attr('data-siba-refresh');
        if (refresh !== undefined && refresh !== null && refresh !== '') {
            request.refresh = refresh;
        }

        var url = typeof buildUrl === 'function'
            ? buildUrl(admin_url + 'siba_leads/kanban_column', request)
            : (admin_url + 'siba_leads/kanban_column?' + $.param(request));

        return $.getJSON(url)
            .done(function (res) {
                if (token !== sibaKanbanLoadToken) {
                    return;
                }
                $col.find('.siba-kanban-skeleton').remove();
                $col.attr('data-siba-loaded', '1');

                var $list = $col.find('.leads-status');
                var $loadMore = $list.children('.kanban-load-more');
                var $empty = $list.children('.kanban-empty');
                $list.children('li.lead-kan-ban').remove();

                if (res && res.html) {
                    if ($loadMore.length) {
                        $loadMore.before(res.html);
                    } else {
                        $list.prepend(res.html);
                    }
                }

                var count = (res && res.count) ? parseInt(res.count, 10) : $col.find('li.lead-kan-ban').length;
                var page = (res && res.page) ? parseInt(res.page, 10) : 1;
                var totalPages = (res && typeof res.total_pages !== 'undefined')
                    ? parseInt(res.total_pages, 10)
                    : (parseInt($col.attr('data-total-pages'), 10) || 0);

                $col.attr('data-total', count);
                $col.attr('data-total-pages', totalPages);
                $loadMore.find('a').attr('data-page', page);
                $loadMore.find('a').toggleClass('disabled', !(res && res.has_more));
                $loadMore.toggleClass('hide', !count || !(res && res.has_more));
                $empty.toggleClass('hide', !!count);

                if (typeof $ !== 'undefined' && $.fn.tooltip) {
                    $col.find('[data-toggle="tooltip"]').tooltip({ container: 'body' });
                }
            })
            .fail(function () {
                if (token !== sibaKanbanLoadToken) {
                    return;
                }
                $col.find('.siba-kanban-skeleton').remove();
                $col.attr('data-siba-loaded', '1');
                siba_leads_sync_column_empty_state($col);
            });
    };

    window.siba_leads_apply_intro_sms_status = function ($btn, resp) {
        var labels = window.sibaLeadsIntroSmsLabels || {};
        var state = resp.status || (resp.already_sent ? 'sent' : 'new');
        var sent = state === 'sent', queued = state === 'pending' || state === 'processing';
        var blocked = sent || queued || state === 'unknown' || (window.sibaLeadsIntroSmsMode || 'manual') !== 'manual';
        var text = sent ? labels.sent : (state === 'processing' ? (labels.processing || labels.queued) : (queued ? labels.queued : (state === 'unknown' ? labels.unknown : (state === 'failed' ? labels.failedState : labels.send))));
        $btn.removeClass('btn-success btn-default disabled').addClass(sent ? 'btn-success' : 'btn-default');
        if (blocked) $btn.addClass('disabled');
        $btn.attr('data-intro-status', state).attr('data-intro-sent', sent ? '1' : '0').data('intro-sent', sent ? 1 : 0);
        $btn.find('.siba-intro-sms-label').text(text || labels.send || 'Introduction SMS');
        $btn.attr('title', text || '').attr('data-original-title', text || '');
    };

    window.siba_leads_refresh_intro_sms_status = function () {
        var $btn = $('#siba-leads-intro-sms-btn');
        var id = $btn.attr('data-lead-id');
        if (!$btn.length || !id) return;
        var revision = Number($btn.data('intro-status-revision')) || 0;
        $.ajax({type: 'get', url: admin_url + 'siba_leads/intro_sms_status/' + encodeURIComponent(id), dataType: 'json'})
            .done(function (resp) { if (resp && resp.status && document.contains($btn[0]) && revision === (Number($btn.data('intro-status-revision')) || 0) && !$btn.hasClass('is-loading')) window.siba_leads_apply_intro_sms_status($btn, resp); });
    };
    $(document).on('shown.bs.modal', '#lead-modal', window.siba_leads_refresh_intro_sms_status);
    $(window.siba_leads_refresh_intro_sms_status);

    window.siba_leads_send_intro_sms = function (leadId, btnEl) {
        leadId = parseInt(leadId, 10) || 0;
        if (!leadId) {
            return;
        }

        var labels = window.sibaLeadsIntroSmsLabels || {};
        var mode = window.sibaLeadsIntroSmsMode || 'manual';
        var $btn = btnEl ? $(btnEl) : $('#siba-leads-intro-sms-btn');
        if (['pending', 'processing', 'unknown'].indexOf($btn.attr('data-intro-status')) !== -1) return;

        if ($btn.length && ($btn.data('intro-sent') == 1 || $btn.attr('data-intro-sent') === '1')) {
            if (typeof alert_float === 'function') {
                alert_float('info', labels.sent || 'Introduction SMS already sent');
            }
            return;
        }

        if (mode !== 'manual' || ($btn.length && $btn.attr('data-intro-mode') === 'automated')) {
            if (typeof alert_float === 'function') {
                alert_float('warning', labels.manualOnly || 'Introduction SMS is automated');
            }
            return;
        }

        if ($btn.hasClass('is-loading')) {
            return;
        }

        if (!window.confirm(labels.confirm || 'Send introduction SMS?')) {
            return;
        }

        $btn.addClass('is-loading disabled');
        $btn.data('intro-status-revision', (Number($btn.data('intro-status-revision')) || 0) + 1);
        var $label = $btn.find('.siba-intro-sms-label');
        if ($label.length) {
            $label.data('prev-text', $label.text());
            $label.text(labels.sending || 'Sending…');
        }

        $.ajax({
            type: 'post',
            url: admin_url + 'siba_leads/send_intro_sms/' + leadId,
            dataType: 'json'
        }).done(function (resp) {
            $btn.data('intro-status-revision', (Number($btn.data('intro-status-revision')) || 0) + 1);
            resp = resp || {};
            if (resp.status || resp.already_sent) window.siba_leads_apply_intro_sms_status($btn, resp);
            if (resp.success || resp.already_sent) {
                if (typeof alert_float === 'function') {
                    alert_float(resp.already_sent ? 'success' : 'info', resp.message || labels.queued || 'Queued');
                }
                return;
            }

            if (typeof alert_float === 'function') {
                alert_float('danger', resp.message || labels.failed || 'Failed');
            }
            if (!resp.status && $label.length && $label.data('prev-text')) {
                $label.text($label.data('prev-text'));
            }
            if (!resp.status) $btn.removeClass('disabled');
        }).fail(function (xhr) {
            $btn.data('intro-status-revision', (Number($btn.data('intro-status-revision')) || 0) + 1);
            var msg = labels.failed || 'Failed';
            if (xhr && xhr.status === 403) {
                msg = labels.denied || msg;
            }
            if (typeof alert_float === 'function') {
                alert_float('danger', msg);
            }
            if ($label.length && $label.data('prev-text')) {
                $label.text($label.data('prev-text'));
            }
            $btn.removeClass('disabled');
            window.siba_leads_refresh_intro_sms_status();
        }).always(function () {
            $btn.removeClass('is-loading');
        });
    };

    window.siba_leads_ai_call_guide = function (leadId) {
        leadId = parseInt(leadId, 10) || 0;
        if (!leadId) {
            return;
        }

        var $wrap = $('#siba-leads-ai-call-guide-wrap');
        if (!$wrap.length) {
            $wrap = $('<div id="siba-leads-ai-call-guide-wrap"></div>').appendTo('body');
        }

        var title = (window.sibaLeadsAiCallGuideTitle || 'راهنمای تماس هوشمند');
        var loadingText = (window.sibaLeadsAiCallGuideLoading || 'در حال ساخت راهنمای تماس…');
        var closeLabel = (window.sibaLeadsAiCallGuideClose || 'بستن');

        $wrap.html(
            '<div class="modal fade siba-ai-call-guide-modal" id="siba-ai-call-guide-modal" tabindex="-1" role="dialog">' +
            '<div class="modal-dialog modal-lg" role="document">' +
            '<div class="modal-content">' +
            '<div class="modal-header">' +
            '<button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>' +
            '<h4 class="modal-title">' + $('<div/>').text(title).html() + ' <small class="text-muted">#' + leadId + '</small></h4>' +
            '</div>' +
            '<div class="modal-body">' +
            '<div class="siba-ai-call-guide-loading"><i class="fa fa-spinner fa-spin"></i> ' + $('<div/>').text(loadingText).html() + '</div>' +
            '<div class="siba-ai-call-guide-body hide"></div>' +
            '</div>' +
            '<div class="modal-footer">' +
            '<button type="button" class="btn btn-default" data-dismiss="modal">' + $('<div/>').text(closeLabel).html() + '</button>' +
            '</div>' +
            '</div></div></div>'
        );

        var $modal = $wrap.find('#siba-ai-call-guide-modal');
        $modal.modal('show');

        var $btn = $('.siba-lead-card[data-lead-id="' + leadId + '"] .siba-lead-card__ai-btn');
        $btn.addClass('is-loading');

        var done = function () {
            $btn.removeClass('is-loading');
        };

        var showContent = function (content) {
            $modal.find('.siba-ai-call-guide-loading').addClass('hide');
            $modal.find('.siba-ai-call-guide-body').removeClass('hide').text(content);
        };

        var showError = function (msg, level) {
            msg = msg || window.sibaLeadsAiCallGuideError || 'خطا در دریافت راهنما';
            showContent(msg);
            if (typeof alert_float === 'function') {
                alert_float(level || 'warning', msg);
            }
        };

        // AI calls always run server-side — never accept/use API keys in the browser.
        $.ajax({
            type: 'post',
            url: admin_url + 'siba_leads/ai_call_guide/' + leadId,
            dataType: 'json',
            timeout: 130000
        }).done(function (res) {
            done();
            if (res && res.success && res.content) {
                showContent(res.content);
            } else {
                showError((res && res.message) ? res.message : '');
            }
        }).fail(function (xhr) {
            done();
            var msg = window.sibaLeadsAiCallGuideError || 'خطا در دریافت راهنما';
            if (xhr && xhr.status === 403) {
                msg = window.sibaLeadsAiCallGuideDenied || msg;
            }
            showError(msg, 'danger');
        });
    };

    window.siba_leads_add_fin_approve_req = function (id) {
        if (!id) {
            return;
        }

        var $wrap = $('#siba-leads-fin-modal-wrap');
        if (!$wrap.length) {
            $wrap = $('<div id="siba-leads-fin-modal-wrap"></div>').appendTo('body');
        }

        $.ajax({
            type: 'post',
            url: admin_url + 'siba_license/add_fin_approve_req_show/' + id,
            success: function (comment) {
                comment = typeof comment === 'string' ? JSON.parse(comment) : comment;
                if (!comment || comment.success === false) {
                    if (comment && comment.buyer_type === 'customer' && comment.edit_url) {
                        if (comment.message) {
                            window.alert(comment.message);
                        }
                        window.location.href = comment.edit_url;
                        return;
                    }
                    if (comment && comment.need_complete_lead && typeof window.siba_leads_prompt_complete_lead === 'function') {
                        window.siba_leads_prompt_complete_lead(comment.lead_id || 0, comment.message || '');
                        return;
                    }
                    if (typeof alert_float === 'function') {
                        alert_float('warning', (comment && comment.message) ? comment.message : 'Error');
                    }
                    return;
                }
                $wrap.html(comment.view);
                var $form = $wrap.find('#add_product_group_form');
                if ($form.length && !$form.find('[name="siba_leads_return"]').length) {
                    $form.append('<input type="hidden" name="siba_leads_return" value="1">');
                }
                $('#add_inv_approve_reques-modal').modal('show');
            }
        });
    };

    window.siba_leads_mark_order_paid = function (id) {
        if (!id) {
            return;
        }
        var message = window.sibaLeadsMarkPaidConfirm || '';
        if (message && !window.confirm(message)) {
            return;
        }
        $.ajax({
            type: 'post',
            url: admin_url + 'siba_license/mark_order_paid/' + id,
            dataType: 'json',
            success: function (res) {
                if (res && res.success) {
                    if (typeof siba_leads_kanban === 'function') {
                        siba_leads_kanban();
                    } else {
                        window.location.reload();
                    }
                    return;
                }
                alert((res && res.message) || message);
            }
        });
    };

    var sibaBoardRequest = null;
    window.siba_leads_init_loaded_board = function () {
        siba_leads_init_status_sortable();
        siba_leads_init_card_sortable();
        if ($.fn.tooltip) $('#kan-ban [data-toggle="tooltip"]').tooltip({ container: 'body' });
        if (typeof fix_kanban_height === 'function') fix_kanban_height(290, 360);
        $('.kan-ban-col').each(function () { siba_leads_sync_column_empty_state($(this)); });
    };

    window.siba_leads_kanban = function () {
        if (!$('#kan-ban').length) return;
        var parameters = siba_leads_build_kanban_params();
        var refresh = {};
        $('.kan-ban-col').each(function () {
            var status = $(this).attr('data-col-status-id');
            var total = parseInt($(this).attr('data-total'), 10) || 0;
            if (status && total > 0) refresh[status] = total;
        });
        if (Object.keys(refresh).length) parameters.refresh = refresh;
        var token = ++sibaKanbanLoadToken;
        if (sibaBoardRequest) sibaBoardRequest.abort();
        $('#kan-ban').attr('aria-busy', 'true');
        $('.siba-leads-workspace').addClass('is-loading');
        sibaBoardRequest = $.getJSON(admin_url + 'siba_leads/kanban_board', parameters)
            .done(function (response) {
                if (token !== sibaKanbanLoadToken) return;
                if (!response || !response.success || typeof response.html !== 'string') {
                    if (typeof alert_float === 'function') alert_float('warning', window.sibaLeadsKanbanLoadFailed || 'بارگذاری برد انجام نشد؛ دوباره تلاش کنید.');
                    return;
                }
                $('#kan-ban').html(response.html);
                siba_leads_init_loaded_board();
            })
            .fail(function (xhr, status) {
                if (token !== sibaKanbanLoadToken || status === 'abort') return;
                if (typeof alert_float === 'function') alert_float('warning', window.sibaLeadsKanbanLoadFailed || 'بارگذاری برد انجام نشد؛ دوباره تلاش کنید.');
            })
            .always(function () {
                if (token !== sibaKanbanLoadToken) return;
                sibaBoardRequest = null;
                $('#kan-ban').attr('aria-busy', 'false');
                $('.siba-leads-workspace').removeClass('is-loading');
            });
    };

    function normalizeLabel(text) {
        return String(text || '')
            .replace(/\s+/g, ' ')
            .trim()
            .toLowerCase();
    }

    function hideLeadProfileFields($modal) {
        var labels = window.sibaLeads.hideLeadFields || {};
        var hideSet = {};

        Object.keys(labels).forEach(function (key) {
            hideSet[normalizeLabel(labels[key])] = true;
        });

        // Always hide these in edit mode (Siba uses permissions / notes instead).
        $modal.find('[name="lead_value"]').closest('.form-group').addClass('siba-hide-lead-field');
        $modal.find('#default_language, [name="default_language"]').closest('.form-group').addClass('siba-hide-lead-field');

        // Last contact: profile/view only — do not submit from edit form.
        $modal.find('[name="lastcontact"], #lastcontact').each(function () {
            var $input = $(this);
            $input.closest('.form-group').addClass('siba-hide-lead-field');
            $input.prop('disabled', true);
        });

        // Public checkbox: visibility is controlled by Siba lead permissions.
        $modal.find('#lead_public, [name="is_public"]').each(function () {
            var $input = $(this);
            var $wrap = $input.closest('.checkbox, .checkbox-inline, .form-group');
            $wrap.addClass('siba-hide-lead-field');

            // Perfex sets is_public=0 when checkbox is absent from POST — preserve current value.
            if ($input.is(':checkbox') && $input.is(':checked')) {
                var $form = $input.closest('form');
                if ($form.length && !$form.find('input[type="hidden"][name="is_public"]').length) {
                    $('<input>', { type: 'hidden', name: 'is_public', value: '1' }).appendTo($form);
                }
            }
            $input.prop('disabled', true);
        });

        // Whatsapp Enable custom field (and any configured hide labels).
        $modal.find('.form-group').each(function () {
            var $group = $(this);
            if ($group.hasClass('siba-lead-location-province')
                || $group.hasClass('siba-lead-location-city')
                || $group.hasClass('siba-lead-profile-position')
                || $group.hasClass('siba-lead-profile-job-group')
                || $group.hasClass('siba-lead-profile-national-code')) {
                return;
            }
            var labelText = normalizeLabel($group.find('label.control-label, label').first().text().replace('*', ''));
            if (!labelText) {
                return;
            }
            if (hideSet[labelText] || labelText.indexOf('whatsapp enable') !== -1 || labelText.indexOf('whatsapp') !== -1) {
                $group.addClass('siba-hide-lead-field');
                $group.find('input, select, textarea').each(function () {
                    var $el = $(this);
                    $el.removeAttr('required')
                        .removeAttr('data-custom-field-required')
                        .removeAttr('data-fieldto')
                        .prop('disabled', true);
                    if ($el.is('select')) {
                        $el.selectpicker('refresh');
                    }
                });
            }
        });

        // View mode: match localized labels (+ public / whatsapp / value / language).
        $modal.find('#leadViewWrapper dt.lead-field-heading').each(function () {
            var label = normalizeLabel($(this).text());
            if (hideSet[label] || label.indexOf('whatsapp') !== -1) {
                $(this).addClass('siba-hide-lead-field');
                $(this).next('dd').addClass('siba-hide-lead-field');
            }
        });
    }

    function getLocationLabels() {
        return window.sibaLeadsLocationLabels || {
            province: 'Province',
            city: 'City',
            select: 'Select',
            loading: 'Loading...',
            pickProvinceFirst: 'Select province first'
        };
    }

    function buildProvinceOptions(selectedId) {
        var labels = getLocationLabels();
        var provinces = window.sibaLeadsProvinces || [];
        var opts = '<option value="">' + labels.select + '</option>';
        $.each(provinces, function (i, province) {
            var id = String(province.province_id);
            opts += '<option value="' + id + '"' + (String(selectedId) === id ? ' selected' : '') + '>' + province.province_name + '</option>';
        });
        return opts;
    }

    function buildCityOptions(cities, selectedId) {
        var labels = getLocationLabels();
        var opts = '<option value="">' + labels.select + '</option>';
        $.each(cities || [], function (i, city) {
            var id = String(city.city_id);
            opts += '<option value="' + id + '"' + (String(selectedId) === id ? ' selected' : '') + '>' + city.city_name + '</option>';
        });
        return opts;
    }

    function getLeadEditPanel($modal) {
        var $panels = $modal.find('.lead-edit');
        if ($panels.length <= 1) {
            return $panels.first();
        }

        return $panels.filter(function () {
            return $(this).find('select[name="status"], select#status').length > 0;
        }).first();
    }

    function isLeadEditPanelOpen($modal) {
        var $panel = getLeadEditPanel($modal);
        return $panel.length > 0 && !$panel.hasClass('hide');
    }

    function isEditingExistingLead($modal) {
        return !!String($modal.find('input[name="leadid"]').val() || '').trim();
    }

    function canInitLeadLocationFields($modal) {
        return !isEditingExistingLead($modal) || isLeadEditPanelOpen($modal);
    }

    function isRtlUi() {
        return (typeof isRTL !== 'undefined' && (isRTL === true || isRTL === 'true'))
            || document.documentElement.getAttribute('dir') === 'rtl'
            || document.body.classList.contains('rtl');
    }

    function getSelectpickerValue($select) {
        if (!$select || !$select.length) {
            return '';
        }

        if ($select.parent().hasClass('bootstrap-select')) {
            var val = $select.selectpicker('val');
            if (Array.isArray(val)) {
                val = val[0] || '';
            }
            return String(val || '');
        }

        return String($select.val() || '');
    }

    function destroyLocationSelectpicker($select) {
        if (!$select || !$select.length || !$select.parent().hasClass('bootstrap-select')) {
            return;
        }

        try {
            $select.selectpicker('destroy');
        } catch (e) {
            // Ignore teardown errors on stale nodes.
        }
    }

    function cleanupLocationPickerArtifacts() {
        $('body > .bs-container').remove();
        $('#lead-modal .siba-lead-location-province .bootstrap-select.open, #lead-modal .siba-lead-location-city .bootstrap-select.open')
            .removeClass('open')
            .find('.dropdown-menu')
            .removeClass('show');
    }

    function closeLocationPickerIfOpen($select) {
        if (!$select || !$select.length || !$select.parent().hasClass('bootstrap-select')) {
            return;
        }

        if ($select.parent().hasClass('open')) {
            $select.selectpicker('toggle');
        }
    }

    function enableLeadModalSelectpicker($select) {
        if (!$select || !$select.length) {
            return;
        }

        $select.prop('disabled', false).removeAttr('disabled');

        var $wrap = $select.parent('.bootstrap-select');
        if (!$wrap.length) {
            return;
        }

        $wrap.removeClass('disabled');
        $wrap.find('button.dropdown-toggle')
            .prop('disabled', false)
            .removeAttr('disabled')
            .removeClass('disabled')
            .attr('aria-disabled', 'false');
        $select.selectpicker('refresh');
    }

    function mountLocationSelectpicker($select) {
        if (!$select || !$select.length) {
            return;
        }

        $select.prop('disabled', false).removeAttr('disabled');

        if ($select.parent().hasClass('bootstrap-select')) {
            enableLeadModalSelectpicker($select);
            return;
        }

        cleanupLocationPickerArtifacts();

        $select.selectpicker({
            showSubtext: true,
            width: $select.data('width') || '100%',
            dropupAuto: false
        });
        enableLeadModalSelectpicker($select);
    }

    function ensureLeadModalSelectsEnabled($modal) {
        if (!$modal || !$modal.length) {
            return;
        }

        if (isEditingExistingLead($modal) && !isLeadEditPanelOpen($modal)) {
            return;
        }

        var $form = $modal.find('#lead_form');
        if (!$form.length) {
            return;
        }

        if (!$modal.find('.lead-save-btn').length) {
            return;
        }

        $form.find([
            '#siba_lead_province_id',
            '#siba_lead_city_id',
            '#siba_lead_position_id',
            '#siba_lead_job_group_id'
        ].join(', ')).each(function () {
            enableLeadModalSelectpicker($(this));
        });
    }

    function citiesDatasetReady() {
        return typeof window.sibaLeadsCitiesByProvince !== 'undefined'
            && window.sibaLeadsCitiesByProvince !== null
            && !Array.isArray(window.sibaLeadsCitiesByProvince);
    }

    function getCitiesForProvince(provinceId) {
        if (!citiesDatasetReady() || !provinceId) {
            return null;
        }

        var grouped = window.sibaLeadsCitiesByProvince;
        var key = String(provinceId);
        if (Object.prototype.hasOwnProperty.call(grouped, key)) {
            return grouped[key];
        }
        if (Object.prototype.hasOwnProperty.call(grouped, provinceId)) {
            return grouped[provinceId];
        }

        return [];
    }

    function renderLeadCityOptions($citySelect, cities, selectedCityId) {
        closeLocationPickerIfOpen($citySelect);
        $citySelect.prop('disabled', false).removeAttr('disabled');
        $citySelect.html(buildCityOptions(normalizeCityRows(cities), selectedCityId));

        if ($citySelect.parent().hasClass('bootstrap-select')) {
            if (selectedCityId) {
                $citySelect.selectpicker('val', String(selectedCityId));
            }
            enableLeadModalSelectpicker($citySelect);
            return;
        }

        mountLocationSelectpicker($citySelect);
        if (selectedCityId) {
            $citySelect.selectpicker('val', String(selectedCityId));
            enableLeadModalSelectpicker($citySelect);
        }
    }

    function normalizeCityRows(rows) {
        if (!Array.isArray(rows)) {
            return [];
        }

        return rows.filter(function (row) {
            return row
                && row.city_id !== null
                && row.city_id !== undefined
                && String(row.city_id) !== ''
                && row.city_name;
        });
    }

    function hideLeadCountryField($form) {
        if (!$form || !$form.length || $form.find('input[data-siba-default-country]').length) {
            return;
        }

        var $country = $form.find('select[name="country"], #country').first();
        if (!$country.length) {
            return;
        }

        var countryId = getSelectpickerValue($country) || $country.val() || '';
        if (!countryId && window.sibaLeadsDefaultCountryId) {
            countryId = String(window.sibaLeadsDefaultCountryId);
        }

        destroyLocationSelectpicker($country);

        $('<input>', {
            type: 'hidden',
            name: 'country',
            value: countryId,
            'data-siba-default-country': '1'
        }).appendTo($form);

        $country.prop('disabled', true).removeAttr('name').removeAttr('id');
        $country.closest('.form-group').addClass('siba-hide-lead-field').hide();
    }

    function forceLeadModalSelectFullWidth($bs) {
        if (!$bs || !$bs.length) {
            return;
        }
        $bs.addClass('form-control');
        var el = $bs.get(0);
        if (!el || !el.style || !el.style.setProperty) {
            return;
        }
        el.style.setProperty('display', 'block', 'important');
        el.style.setProperty('float', 'none', 'important');
        el.style.setProperty('flex', '1 1 0%', 'important');
        el.style.setProperty('width', '100%', 'important');
        el.style.setProperty('min-width', '0', 'important');
        el.style.setProperty('max-width', 'none', 'important');
        var btn = $bs.children('.dropdown-toggle').get(0);
        if (btn && btn.style && btn.style.setProperty) {
            btn.style.setProperty('width', '100%', 'important');
        }
    }

    function fixLeadModalStatusSourceFields($modal) {
        $modal.find('.form-group-select-input-status, .form-group-select-input-source').each(function () {
            var $wrap = $(this);
            // Drop Perfex loading skeleton so the empty bordered ::after box disappears.
            $wrap.removeClass('select-placeholder').addClass('siba-inline-select-ready');
            $wrap.find('.select-placeholder').removeClass('select-placeholder');
            $wrap.css({
                display: 'block',
                width: '100%',
                maxWidth: '100%'
            });

            var $group = $wrap.children('.input-group').first();
            if (!$group.length) {
                $group = $wrap.find('.input-group').first();
            }
            if ($group.length) {
                var groupEl = $group.get(0);
                if (groupEl && groupEl.style && groupEl.style.setProperty) {
                    groupEl.style.setProperty('display', 'flex', 'important');
                    groupEl.style.setProperty('width', '100%', 'important');
                    groupEl.style.setProperty('max-width', '100%', 'important');
                    groupEl.style.setProperty('float', 'none', 'important');
                    groupEl.style.setProperty('visibility', 'visible', 'important');
                    groupEl.style.setProperty('opacity', '1', 'important');
                    groupEl.style.setProperty('box-sizing', 'border-box', 'important');
                }
            }

            var $select = $wrap.find('select.selectpicker, select._select_input_group').first();
            if (!$select.length) {
                return;
            }

            $select.addClass('form-control');
            $select.attr('data-width', '100%');

            if (!$select.parent().hasClass('bootstrap-select')) {
                $select.selectpicker({
                    showSubtext: true,
                    width: '100%'
                });
            } else {
                try {
                    $select.selectpicker('destroy');
                } catch (e) { /* ignore */ }
                // destroy leaves the select; re-apply classes then rebuild
                $select.addClass('selectpicker form-control');
                $select.selectpicker({
                    showSubtext: true,
                    width: '100%'
                });
            }

            $wrap.removeClass('select-placeholder');
            var $bs = $select.parent('.bootstrap-select');
            forceLeadModalSelectFullWidth($bs);

            var $addon = $group.find('> .input-group-btn').first();
            if ($addon.length) {
                var addonEl = $addon.get(0);
                if (addonEl && addonEl.style && addonEl.style.setProperty) {
                    addonEl.style.setProperty('flex', '0 0 auto', 'important');
                    addonEl.style.setProperty('width', 'auto', 'important');
                    addonEl.style.setProperty('display', 'flex', 'important');
                }
            }
        });
    }

    function bindLeadLocationFieldEvents($modal, $provinceSelect, $citySelect) {
        $provinceSelect.off('.sibaLocation');
        $citySelect.off('.sibaLocation');

        function onProvinceChanged() {
            var provinceId = getSelectpickerValue($provinceSelect);
            loadLeadCities(provinceId, '', $citySelect).always(function () {
                syncLeadLocationHiddenFields($modal);
                updateLeadLocationView(
                    $modal,
                    $provinceSelect.find('option:selected').text(),
                    ''
                );
            });
        }

        $provinceSelect.on('changed.bs.select.sibaLocation', onProvinceChanged);
        $provinceSelect.on('change.sibaLocation', onProvinceChanged);
        $provinceSelect.on('show.bs.select.sibaLocation', function () {
            closeLocationPickerIfOpen($citySelect);
        });

        $citySelect.on('changed.bs.select.sibaLocation', function () {
            syncLeadLocationHiddenFields($modal);
            updateLeadLocationView(
                $modal,
                $provinceSelect.find('option:selected').text(),
                $citySelect.find('option:selected').text()
            );
        });
        $citySelect.on('show.bs.select.sibaLocation', function () {
            closeLocationPickerIfOpen($provinceSelect);
        });
    }

    function ensureLocationHiddenInputs($form) {
        var $stateHidden = $form.find('input[type="hidden"][data-siba-location-sync="state"]');
        var $cityHidden = $form.find('input[type="hidden"][data-siba-location-sync="city"]');

        if (!$stateHidden.length) {
            $stateHidden = $('<input>', {
                type: 'hidden',
                name: 'state',
                'data-siba-location-sync': 'state'
            }).appendTo($form);
        }

        if (!$cityHidden.length) {
            $cityHidden = $('<input>', {
                type: 'hidden',
                name: 'city',
                'data-siba-location-sync': 'city'
            }).appendTo($form);
        }

        return {
            state: $stateHidden,
            city: $cityHidden
        };
    }

    function syncLeadLocationHiddenFields($scope) {
        var $form = $scope.find('#lead_form');
        if (!$form.length) {
            return;
        }

        var $province = $form.find('#siba_lead_province_id');
        var $city = $form.find('#siba_lead_city_id');
        if (!$province.length || !$city.length) {
            return;
        }

        var provinceName = $province.find('option:selected').text() || '';
        var cityName = $city.find('option:selected').text() || '';
        if (getSelectpickerValue($province) === '') {
            provinceName = '';
        }
        if (getSelectpickerValue($city) === '') {
            cityName = '';
        }

        var hidden = ensureLocationHiddenInputs($form);
        hidden.state.val(provinceName);
        hidden.city.val(cityName);
    }

    function refreshLeadLocationPickers($modal) {
        var $form = $modal.find('#lead_form');
        if (!$form.length) {
            return $.Deferred().resolve().promise();
        }

        var $province = $form.find('#siba_lead_province_id');
        var $city = $form.find('#siba_lead_city_id');
        if (!$province.length || !$city.length) {
            return $.Deferred().resolve().promise();
        }

        var seed = window.sibaLeadLocationSeed || null;
        var provinceId = getSelectpickerValue($province);
        var cityId = getSelectpickerValue($city);

        if (!provinceId && seed && seed.province_id) {
            provinceId = String(seed.province_id);
        }
        if (!cityId && seed && seed.city_id) {
            cityId = String(seed.city_id);
        }

        if (provinceId) {
            mountLocationSelectpicker($province);
            $province.selectpicker('val', provinceId);
            enableLeadModalSelectpicker($province);
        } else {
            mountLocationSelectpicker($province);
        }

        if (!provinceId) {
            mountLocationSelectpicker($city);
            enableLeadModalSelectpicker($city);
            syncLeadLocationHiddenFields($modal);
            return $.Deferred().resolve().promise();
        }

        return loadLeadCities(provinceId, cityId, $city).always(function () {
            syncLeadLocationHiddenFields($modal);
            enableLeadModalSelectpicker($city);
            enableLeadModalSelectpicker($province);
        });
    }

    function loadLeadCities(provinceId, selectedCityId, $citySelect) {
        var labels = getLocationLabels();
        var citiesUrl = window.sibaLeadsCitiesUrl || (admin_url + 'siba_leads/get_cities');
        provinceId = String(provinceId || '');
        var deferred = $.Deferred();

        if (!provinceId) {
            renderLeadCityOptions($citySelect, [], '');
            deferred.resolve();
            return deferred.promise();
        }

        var localCities = getCitiesForProvince(provinceId);
        if (localCities !== null) {
            renderLeadCityOptions($citySelect, localCities, selectedCityId);
            deferred.resolve(localCities);
            return deferred.promise();
        }

        if ($citySelect.parent().hasClass('bootstrap-select')) {
            $citySelect.html('<option value="">' + labels.loading + '</option>');
            $citySelect.selectpicker('refresh');
        } else {
            $citySelect.html('<option value="">' + labels.loading + '</option>');
            mountLocationSelectpicker($citySelect);
        }

        $.ajax({
            url: citiesUrl,
            type: 'POST',
            data: { province_id: provinceId },
            dataType: 'json'
        }).done(function (cities) {
            renderLeadCityOptions($citySelect, cities, selectedCityId);
            deferred.resolve(cities);
        }).fail(function () {
            renderLeadCityOptions($citySelect, [], '');
            deferred.reject();
        });

        return deferred.promise();
    }

    function updateLeadLocationView($modal, provinceName, cityName) {
        var labels = getLocationLabels();
        var $col = $modal.find('.lead-information-col').first();
        var $addressDt = $col.find('dt.lead-field-heading').filter(function () {
            var text = normalizeLabel($(this).text());
            return text.indexOf('address') !== -1 || text.indexOf('آدرس') !== -1;
        }).first();

        if (!$addressDt.length) {
            return;
        }

        var $cityDt = $addressDt.next('dd').next('dt.lead-field-heading');
        var $stateDt = $cityDt.next('dd').next('dt.lead-field-heading');

        if ($cityDt.length) {
            $cityDt.text(labels.city);
            $cityDt.next('dd').text(cityName || '—');
        }
        if ($stateDt.length) {
            $stateDt.text(labels.province);
            $stateDt.next('dd').text(provinceName || '—');
        }
    }

    function replaceLeadLocationFields($modal) {
        var $form = $modal.find('#lead_form');
        if (!$form.length) {
            return;
        }

        if (!canInitLeadLocationFields($modal)) {
            return;
        }

        if ($form.find('#siba_lead_province_id').length) {
            if (!$form.data('sibaLocationReady')) {
                $form.data('sibaLocationReady', true);
            }
            hideLeadCountryField($form);
            bindLeadLocationFieldEvents(
                $modal,
                $form.find('#siba_lead_province_id'),
                $form.find('#siba_lead_city_id')
            );
            refreshLeadLocationPickers($modal);
            return;
        }

        if ($form.data('sibaLocationPending')) {
            return;
        }
        $form.data('sibaLocationPending', true);

        var labels = getLocationLabels();
        var seed = window.sibaLeadLocationSeed || null;
        var $cityInput = $form.find('input[name="city"]');
        var $stateInput = $form.find('input[name="state"]');

        if (!$cityInput.length && !$stateInput.length) {
            $form.removeData('sibaLocationPending');
            return;
        }

        var selectedProvince = seed ? String(seed.province_id || '') : '';
        var selectedCity = seed ? String(seed.city_id || '') : '';
        var $legacyCityGroup = $cityInput.closest('.form-group');
        var $legacyStateGroup = $stateInput.closest('.form-group');
        var $addressGroup = $form.find('#address, textarea[name="address"]').first().closest('.form-group');

        $cityInput.prop('disabled', true).removeAttr('name').removeAttr('id');
        $stateInput.prop('disabled', true).removeAttr('name').removeAttr('id');
        ensureLocationHiddenInputs($form);

        var $provinceGroup = $('<div class="form-group siba-lead-location-province"></div>');
        $provinceGroup.append('<label class="control-label">' + labels.province + '</label>');
        var $provinceSelect = $('<select>', {
            id: 'siba_lead_province_id',
            name: 'province_id',
            class: 'form-control selectpicker',
            'data-none-selected-text': labels.select
        });
        $provinceSelect.html(buildProvinceOptions(selectedProvince));
        $provinceGroup.append($provinceSelect);

        var $cityGroup = $('<div class="form-group siba-lead-location-city"></div>');
        $cityGroup.append('<label class="control-label">' + labels.city + '</label>');
        var $citySelect = $('<select>', {
            id: 'siba_lead_city_id',
            name: 'city_id',
            class: 'form-control selectpicker',
            'data-none-selected-text': labels.select
        });
        $citySelect.html('<option value="">' + labels.pickProvinceFirst + '</option>');
        $cityGroup.append($citySelect);

        if ($legacyStateGroup.length) {
            $provinceGroup.insertAfter($legacyStateGroup);
        } else if ($legacyCityGroup.length) {
            $provinceGroup.insertBefore($legacyCityGroup);
        } else if ($addressGroup.length) {
            $provinceGroup.insertAfter($addressGroup);
        } else {
            $form.find('.col-md-6').last().append($provinceGroup);
        }
        $cityGroup.insertAfter($provinceGroup);

        $legacyCityGroup.remove();
        $legacyStateGroup.remove();
        hideLeadCountryField($form);

        mountLocationSelectpicker($provinceSelect);
        mountLocationSelectpicker($citySelect);
        if (selectedProvince) {
            $provinceSelect.selectpicker('val', selectedProvince);
            enableLeadModalSelectpicker($provinceSelect);
        }
        enableLeadModalSelectpicker($citySelect);
        bindLeadLocationFieldEvents($modal, $provinceSelect, $citySelect);

        $form.off('submit.sibaLocation').on('submit.sibaLocation', function () {
            syncLeadLocationHiddenFields($modal);
        });

        if (selectedProvince) {
            loadLeadCities(selectedProvince, selectedCity, $citySelect).always(function () {
                syncLeadLocationHiddenFields($modal);
                updateLeadLocationView(
                    $modal,
                    seed && seed.province_name ? seed.province_name : $provinceSelect.find('option:selected').text(),
                    seed && seed.city_name ? seed.city_name : $citySelect.find('option:selected').text()
                );
            });
        } else {
            syncLeadLocationHiddenFields($modal);
            updateLeadLocationView(
                $modal,
                seed && seed.province_name ? seed.province_name : '',
                seed && seed.city_name ? seed.city_name : ''
            );
        }

        $form.data('sibaLocationReady', true);
        $form.removeData('sibaLocationPending');
    }

    function getProfileLabels() {
        return window.sibaLeadsProfileLabels || {
            nationalCode: 'National ID',
            phonenumber2: 'Second phone number',
            position: 'Position',
            jobGroup: 'Job group',
            birthDate: 'Birthday',
            select: 'Select'
        };
    }

    function ensureLeadPhone2Field($form, seed) {
        var $existing = $form.find('#siba_lead_phonenumber2, input[name="phonenumber2"]').first();
        if ($existing.length) {
            if (!$existing.attr('id')) {
                $existing.attr('id', 'siba_lead_phonenumber2');
            }
            if (seed && typeof seed.phonenumber2 !== 'undefined' && !$existing.val()) {
                $existing.val(seed.phonenumber2 || '');
            }
            $existing.attr({ maxlength: 50, autocomplete: 'off', dir: 'ltr' });
            var $phoneGroup = $form.find('input[name="phonenumber"]').closest('.form-group');
            var $wrap = $existing.closest('.form-group');
            if ($phoneGroup.length && $wrap.length && !$wrap.prev().is($phoneGroup)) {
                $wrap.insertAfter($phoneGroup);
            }
            return $existing;
        }

        var labels = getProfileLabels();
        var $phoneGroup = $form.find('input[name="phonenumber"]').closest('.form-group');
        var $phone2Group = $('<div class="form-group siba-lead-profile-phonenumber2"></div>');
        $phone2Group.append('<label class="control-label" for="siba_lead_phonenumber2">' + labels.phonenumber2 + '</label>');
        var $phone2Input = $('<input>', {
            type: 'text',
            id: 'siba_lead_phonenumber2',
            name: 'phonenumber2',
            class: 'form-control',
            maxlength: 50,
            autocomplete: 'off',
            dir: 'ltr',
            value: seed ? (seed.phonenumber2 || '') : ''
        });
        $phone2Group.append($phone2Input);
        if ($phoneGroup.length) {
            $phone2Group.insertAfter($phoneGroup);
        } else {
            $form.find('.col-md-6').first().append($phone2Group);
        }
        return $phone2Input;
    }

    function getOrderRequiredFields() {
        return Array.isArray(window.sibaLeadsOrderRequiredFields)
            ? window.sibaLeadsOrderRequiredFields
            : [];
    }

    function appendOrderRequiredStar($label) {
        if (!$label || !$label.length || $label.find('.siba-leads-order-req-star').length) {
            return;
        }
        var title = window.sibaLeadsOrderRequiredStarTitle || '';
        $label.append(
            $('<span>', {
                class: 'siba-leads-order-req-star',
                text: '*',
                title: title
            })
        );
    }

    /**
     * Purple * on labels for fields required to place a Siba order.
     */
    function markLeadOrderRequiredFields($modal) {
        var fields = getOrderRequiredFields();
        if (!fields.length) {
            return;
        }
        var $scope = $modal.find('#lead_form, .lead-wrapper, #tab_lead_profile');
        fields.forEach(function (name) {
            var fieldName = name;
            var $field = $scope.find('[name="' + fieldName + '"]').filter(':visible, select, input, textarea').first();
            if (!$field.length) {
                $field = $scope.find('[name="' + fieldName + '"]').first();
            }
            if (!$field.length) {
                return;
            }
            var $group = $field.closest('.form-group');
            var $label = $group.find('label.control-label').first();
            if (!$label.length && $field.attr('id')) {
                $label = $scope.find('label[for="' + $field.attr('id') + '"]').first();
            }
            appendOrderRequiredStar($label);
            $group.addClass('siba-leads-order-required-field');
        });
    }

    function getAttributionColumns() {
        return $.isArray(window.sibaLeadsAttributionColumns)
            ? window.sibaLeadsAttributionColumns
            : [
                'cta_location',
                'industry',
                'traffic_source',
                'utm_source',
                'utm_medium',
                'utm_campaign',
                'utm_content',
                'utm_term',
                'gclid',
                'gbraid',
                'wbraid',
                'device_type'
            ];
    }

    function getFormMetaLabels() {
        return window.sibaLeadsFormMetaLabels || {
            title: 'Website form info',
            formIdentifier: 'Form ID',
            formSourceLink: 'Form source link',
            formSourcePageTitle: 'Form source page title',
            smsVerification: 'SMS verification',
            smsVerified: 'Verified',
            smsUnverified: 'Not verified',
            trackingId: 'Tracking ID',
            packageNumber: 'Package number',
            requestType: 'Request type',
            descriptionMap: 'More details',
            extraMeta: 'Additional form fields',
            attribution: {}
        };
    }

    function attributionLabel(key) {
        var labels = getFormMetaLabels();
        if (labels.attribution && labels.attribution[key]) {
            return labels.attribution[key];
        }
        return key;
    }

    function escapeHtml(value) {
        return String(value == null ? '' : value)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function formatFormMetaValue(value) {
        var text = String(value == null ? '' : value).trim();
        if (!text) {
            return '';
        }
        if (/^https?:\/\//i.test(text)) {
            return '<a class="siba-lead-form-meta__link" href="' + escapeHtml(text) + '" target="_blank" rel="noopener" dir="ltr">'
                + escapeHtml(text) + '</a>';
        }
        if (/^(\+|0)?[\d\s\-()]{7,}$/.test(text)) {
            return '<span dir="ltr">' + escapeHtml(text) + '</span>';
        }
        return escapeHtml(text);
    }

    function formMetaNativeValues(seed) {
        var values = [
            seed.form_identifier,
            seed.form_source_link,
            seed.form_source_page_title,
            seed.demo_request_tracking_id,
            seed.user_package_number,
            seed.request_type
        ];
        $.each(getAttributionColumns(), function (i, key) {
            values.push(seed[key]);
        });
        return values.map(function (v) {
            return String(v || '').trim().toLowerCase();
        }).filter(Boolean);
    }

    function isNoteDetailKey(key) {
        var normalized = String(key || '').trim().toLowerCase();
        return [
            'توضیحات',
            'توضیح',
            'description',
            'message',
            'note',
            'notes',
            'msg',
            'متن پیام'
        ].indexOf(normalized) !== -1;
    }

    function isDuplicateFormDetailKey(key) {
        var normalized = String(key || '').trim().toLowerCase().replace(/\s+/g, ' ');
        var blocked = [
            'شناسه پیگیری',
            'شناسه پیگیری درخواست فرم',
            'شناسه پیگیری درخواست دمو',
            'شناسه فرم',
            'صفحه مرجع ثبت فرم',
            'لینک صفحه مرجع ثبت فرم',
            'لینک مرجع فرم',
            'عنوان صفحه مرجع فرم',
            'نام و نام خانوادگی',
            'نام',
            'شماره تماس',
            'موبایل',
            'تلفن',
            'نام مجموعه',
            'ایمیل',
            'آدرس ایمیل',
            'فعالیت کسب و کار',
            'form_id',
            'gravity_entry_id',
            'form_entry',
            'track',
            'tracking',
            'ref_title',
            'post_link',
            'post_id',
            'form_identifier',
            'form_source_link',
            'form_source_page_title',
            'demo_request_tracking_id',
            'sms_verification',
            'user_package_number',
            'request_type',
            'package',
            'شماره بسته',
            'شماره بسته کاربر',
            'نوع درخواست',
            'name',
            'affiliate_name',
            'mobile',
            'affiliate_mobile',
            'phonenumber',
            'phone',
            'tel',
            'company',
            'email',
            'activity',
            'unique_id'
        ].concat(getAttributionColumns());
        for (var i = 0; i < blocked.length; i++) {
            if (normalized === String(blocked[i]).toLowerCase()) {
                return true;
            }
        }
        // Soft match common profile duplicates (e.g. "نام کامل").
        if (/^(نام|name|phone|mobile|tel|email|ایمیل|موبایل|تلفن)/.test(normalized)) {
            return true;
        }
        return false;
    }

    function getLeadProfileDuplicateValues($modal, seed) {
        var values = formMetaNativeValues(seed);
        var selectors = [
            'input[name="name"]',
            'input[name="phonenumber"]',
            'input[name="email"]',
            'input[name="company"]'
        ];
        $.each(selectors, function (i, selector) {
            var val = String($modal.find(selector).val() || '').trim().toLowerCase();
            if (val) {
                values.push(val);
            }
        });
        $modal.find('#leadViewWrapper .lead-information-col dd').each(function () {
            var text = String($(this).text() || '').trim().toLowerCase();
            if (text && text !== '—' && text !== '-') {
                values.push(text);
            }
        });
        return values;
    }

    function isDuplicateFormDetail(key, value, seed, profileValues) {
        if (isDuplicateFormDetailKey(key)) {
            return true;
        }
        var v = String(value || '').trim().toLowerCase();
        if (!v) {
            return true;
        }
        var all = profileValues || formMetaNativeValues(seed);
        return all.indexOf(v) !== -1;
    }

    function formMetaHasContent(seed) {
        if (!seed) {
            return false;
        }
        var keys = [
            'form_identifier',
            'form_source_link',
            'form_source_page_title',
            'sms_verification',
            'demo_request_tracking_id',
            'user_package_number',
            'request_type'
        ].concat(getAttributionColumns());
        for (var i = 0; i < keys.length; i++) {
            if (String(seed[keys[i]] || '').trim() !== '') {
                return true;
            }
        }
        if (seed.description_map && typeof seed.description_map === 'object') {
            var mapKeys = Object.keys(seed.description_map);
            for (var m = 0; m < mapKeys.length; m++) {
                if (!isDuplicateFormDetail(mapKeys[m], seed.description_map[mapKeys[m]], seed)) {
                    return true;
                }
            }
        }
        if ($.isArray(seed.meta) && seed.meta.length) {
            return true;
        }
        return false;
    }

    function appendFormMetaChip($wrap, label, valueHtml) {
        if (!valueHtml) {
            return;
        }
        $wrap.append(
            '<div class="siba-lead-form-meta__chip">'
            + '<span class="siba-lead-form-meta__chip-label">' + escapeHtml(label) + '</span>'
            + '<span class="siba-lead-form-meta__chip-value">' + valueHtml + '</span>'
            + '</div>'
        );
    }

    function hideWebsiteCustomFieldDuplicates($modal, seed) {
        if (!seed) {
            return;
        }
        var labels = getFormMetaLabels();
        var labelSet = {};
        var hideLabels = [
            labels.formIdentifier,
            labels.formSourceLink,
            labels.formSourcePageTitle,
            labels.smsVerification,
            labels.trackingId,
            labels.packageNumber,
            labels.requestType,
            'شناسه فرم',
            'لینک مرجع فرم',
            'عنوان صفحه مرجع فرم',
            'شناسه پیگیری درخواست دمو',
            'شماره بسته کاربر',
            'نوع درخواست',
            'تایید پیامک',
            'پیامک'
        ];
        $.each(getAttributionColumns(), function (i, attrKey) {
            hideLabels.push(attributionLabel(attrKey));
            hideLabels.push(attrKey);
        });
        $.each(hideLabels, function (i, label) {
            var key = String(label || '').trim().toLowerCase();
            if (key) {
                labelSet[key] = true;
            }
        });

        var valueSet = {};
        $.each(formMetaNativeValues(seed), function (i, val) {
            valueSet[val] = true;
        });
        if (String(seed.sms_verification || '').trim() !== '') {
            valueSet[String(seed.sms_verification).trim().toLowerCase()] = true;
            valueSet['0'] = true;
            valueSet['1'] = true;
        }

        $modal.find('#leadViewWrapper .lead-information-col').each(function () {
            var $col = $(this);
            var $pairs = $col.find('dt');
            if (!$pairs.length) {
                return;
            }
            $pairs.each(function () {
                var $dt = $(this);
                var $dd = $dt.next('dd');
                var label = String($dt.text() || '').trim().toLowerCase();
                var value = String($dd.text() || '').trim().toLowerCase();
                if (labelSet[label] || (value && valueSet[value])) {
                    $dt.addClass('siba-hide-lead-field');
                    $dd.addClass('siba-hide-lead-field');
                }
            });

            // Hide whole custom-fields column when nothing visible remains.
            var visible = $col.find('dt').filter(function () {
                return !$(this).hasClass('siba-hide-lead-field') && !$(this).hasClass('siba-empty-field');
            }).length;
            if (!visible && $col.find('.lead-info-heading').length) {
                $col.addClass('siba-hide-lead-field');
            }
        });
    }

    function injectLeadFormMeta($modal) {
        var seed = window.sibaLeadFormMetaSeed || null;
        // IMPORTANT: `.lead-view` also matches the top toolbar button — use the wrapper id.
        var $view = $modal.find('#leadViewWrapper');
        if (!$view.length) {
            $view = $modal.find('div.lead-view').first();
        }
        if (!$view.length) {
            return;
        }

        $modal.find('.siba-lead-form-meta-wrap').remove();
        if (!formMetaHasContent(seed)) {
            return;
        }

        var labels = getFormMetaLabels();
        var profileValues = getLeadProfileDuplicateValues($modal, seed);
        var $wrap = $('<div class="col-md-12 col-xs-12 siba-lead-form-meta-wrap"></div>');
        var $card = $('<div class="siba-lead-form-meta"></div>');
        var $header = $('<div class="siba-lead-form-meta__header"></div>');
        $header.append('<h5 class="siba-lead-form-meta__title">' + escapeHtml(labels.title) + '</h5>');

        if (String(seed.sms_verification || '') !== '') {
            var verified = !!seed.sms_verified;
            $header.append(
                '<span class="siba-lead-form-meta__badge ' + (verified ? 'is-verified' : 'is-pending') + '">'
                + escapeHtml(verified ? labels.smsVerified : labels.smsUnverified)
                + '</span>'
            );
        }
        $card.append($header);

        var $chips = $('<div class="siba-lead-form-meta__chips"></div>');
        appendFormMetaChip($chips, labels.formIdentifier, formatFormMetaValue(seed.form_identifier));
        appendFormMetaChip($chips, labels.trackingId, formatFormMetaValue(seed.demo_request_tracking_id));
        appendFormMetaChip($chips, labels.requestType, formatFormMetaValue(seed.request_type));
        appendFormMetaChip($chips, labels.packageNumber, formatFormMetaValue(seed.user_package_number));
        appendFormMetaChip($chips, labels.formSourcePageTitle, formatFormMetaValue(seed.form_source_page_title));
        if (seed.form_source_link) {
            appendFormMetaChip(
                $chips,
                labels.formSourceLink,
                formatFormMetaValue(seed.form_source_link)
            );
        }
        $.each(getAttributionColumns(), function (i, key) {
            appendFormMetaChip($chips, attributionLabel(key), formatFormMetaValue(seed[key]));
        });
        if ($chips.children().length) {
            $card.append($chips);
        }

        var map = seed.description_map || {};
        var noteText = '';
        var uniqueRows = [];
        $.each(Object.keys(map), function (i, key) {
            var val = map[key];
            if (isNoteDetailKey(key) && String(val || '').trim() !== '') {
                if (!noteText) {
                    noteText = String(val).trim();
                }
                return;
            }
            if (isDuplicateFormDetail(key, val, seed, profileValues)) {
                return;
            }
            uniqueRows.push({ key: key, value: val });
        });

        if ($.isArray(seed.meta) && seed.meta.length) {
            var shownKeys = {};
            $.each(uniqueRows, function (i, row) {
                shownKeys[String(row.key).toLowerCase()] = true;
            });
            $.each(seed.meta, function (i, row) {
                var key = row && row.meta_key ? row.meta_key : '';
                var val = row && row.meta_value ? row.meta_value : '';
                if (!key || String(val).trim() === '') {
                    return;
                }
                if (isNoteDetailKey(key)) {
                    if (!noteText) {
                        noteText = String(val).trim();
                    }
                    return;
                }
                if (shownKeys[String(key).toLowerCase()] || isDuplicateFormDetail(key, val, seed, profileValues)) {
                    return;
                }
                uniqueRows.push({ key: key, value: val });
                shownKeys[String(key).toLowerCase()] = true;
            });
        }

        if (noteText) {
            $card.append(
                '<div class="siba-lead-form-meta__note">'
                + '<div class="siba-lead-form-meta__note-label">' + escapeHtml(labels.descriptionMap) + '</div>'
                + '<div class="siba-lead-form-meta__note-text">' + escapeHtml(noteText) + '</div>'
                + '</div>'
            );
        }

        if (uniqueRows.length) {
            var $section = $('<div class="siba-lead-form-meta__section"></div>');
            $section.append('<h6 class="siba-lead-form-meta__section-title">' + escapeHtml(labels.extraMeta) + '</h6>');
            var $extraChips = $('<div class="siba-lead-form-meta__chips siba-lead-form-meta__chips--extra"></div>');
            $.each(uniqueRows, function (i, row) {
                appendFormMetaChip($extraChips, row.key, formatFormMetaValue(row.value));
            });
            $section.append($extraChips);
            $card.append($section);
        }

        // Hide raw JSON description dump in view mode — structured block replaces it.
        $view.find('dd').filter(function () {
            var text = $.trim($(this).text());
            return text.charAt(0) === '{' && (text.indexOf('track') !== -1 || text.indexOf('شناسه') !== -1 || text.indexOf('form_id') !== -1 || text.indexOf('نام') !== -1);
        }).each(function () {
            var $dd = $(this);
            var $dt = $dd.prev('dt');
            var $block = $dd.closest('.col-md-12');
            $dd.addClass('siba-hide-lead-field');
            if ($dt.length) {
                $dt.addClass('siba-hide-lead-field');
            }
            if ($block.length && !$block.find('dt:not(.siba-hide-lead-field), dd:not(.siba-hide-lead-field)').length) {
                $block.addClass('siba-hide-lead-field');
            }
        });

        hideWebsiteCustomFieldDuplicates($modal, seed);

        // Keep email/phone/links readable in RTL profile.
        $view.find('a[href^="mailto:"], a[href^="tel:"], .lead-name').attr('dir', 'ltr');
        $view.find('dd').each(function () {
            var text = String($(this).text() || '').trim();
            if (/@/.test(text) || /^(\+|0)?[\d\s\-()]{7,}$/.test(text) || /^https?:\/\//i.test(text)) {
                $(this).attr('dir', 'ltr');
            }
        });

        $wrap.append($card);

        // Place full-width under the 3 profile columns (after their clearfix).
        var $clear = $view.children('.clearfix').first();
        if ($clear.length) {
            $clear.after($wrap);
        } else {
            var $lastCol = $view.children('.lead-information-col').last();
            if ($lastCol.length) {
                $lastCol.after($wrap);
            } else {
                $view.append($wrap);
            }
        }
    }

    function buildJobGroupOptions(selectedId) {
        var labels = getProfileLabels();
        var groups = window.sibaLeadJobGroups || [];
        var opts = '<option value="">' + labels.select + '</option>';
        $.each(groups, function (i, group) {
            var id = String(group.siba_job_group_id);
            opts += '<option value="' + id + '"' + (String(selectedId) === id ? ' selected' : '') + '>' + group.siba_job_group_name + '</option>';
        });
        return opts;
    }

    function buildPositionOptions(selectedId) {
        var labels = getProfileLabels();
        var positions = window.sibaLeadPositions || [];
        var opts = '<option value="">' + labels.select + '</option>';
        $.each(positions, function (i, position) {
            var id = String(position.siba_position_id);
            opts += '<option value="' + id + '"' + (String(selectedId) === id ? ' selected' : '') + '>' + position.siba_position_name + '</option>';
        });
        return opts;
    }

    function syncLeadProfileTitle($form) {
        var $position = $form.find('#siba_lead_position_id');
        var $title = $form.find('input[name="title"]');
        if (!$position.length || !$title.length) {
            return;
        }

        var positionName = $position.find('option:selected').text() || '';
        if ($position.val() && positionName && positionName !== getProfileLabels().select) {
            $title.val(positionName);
        }
    }

    function updateLeadProfileView($modal) {
        var labels = getProfileLabels();
        var seed = window.sibaLeadProfileSeed || null;
        var $col = $modal.find('.lead-information-col').first();
        if (!$col.length) {
            return;
        }

        var nationalCode = seed ? (seed.national_code || '') : ($modal.find('#siba_lead_national_code').val() || '');
        var $phone2Input = $modal.find('#siba_lead_phonenumber2, input[name="phonenumber2"]').first();
        var phone2 = seed ? (seed.phonenumber2 || '') : ($phone2Input.val() || '');
        var birthDate = seed ? (seed.birth_date || '') : ($modal.find('#siba_lead_birth_date').val() || '');
        var jobGroupName = seed ? (seed.job_group_name || '') : ($modal.find('#siba_lead_job_group_id option:selected').text() || '');
        var positionName = seed ? (seed.position_name || seed.title || '') : ($modal.find('#siba_lead_position_id option:selected').text() || '');
        if ($phone2Input.length) {
            phone2 = $phone2Input.val() || phone2;
        }
        if (!phone2) {
            phone2 = String($col.find('[data-siba-profile-value="phonenumber2"]').text() || '').trim();
            if (phone2 === '-' || phone2 === '—') {
                phone2 = '';
            }
        }

        if ($modal.find('#siba_lead_position_id').length) {
            var selectedPosition = $modal.find('#siba_lead_position_id option:selected').text();
            if (selectedPosition && selectedPosition !== labels.select) {
                positionName = selectedPosition;
            }
        }
        if ($modal.find('#siba_lead_job_group_id').length) {
            var selectedGroup = $modal.find('#siba_lead_job_group_id option:selected').text();
            if (selectedGroup && selectedGroup !== labels.select) {
                jobGroupName = selectedGroup;
            }
        }
        if ($modal.find('#siba_lead_birth_date').length) {
            birthDate = $modal.find('#siba_lead_birth_date').val() || birthDate;
        }

        var $titleDt = $col.find('dt.lead-field-heading').filter(function () {
            var text = normalizeLabel($(this).text());
            return text.indexOf('title') !== -1 || text.indexOf('سمت') !== -1 || text.indexOf('lead_title') !== -1;
        }).first();
        if ($titleDt.length) {
            $titleDt.text(labels.position);
            $titleDt.next('dd').text(positionName || '—');
        }

        function ensureViewField(key, label, value, afterPhone) {
            var $existing = $col.find('dt[data-siba-profile="' + key + '"]');
            if (!$existing.length) {
                var $anchorDt = null;
                if (afterPhone) {
                    $anchorDt = $col.find('dt.lead-field-heading').filter(function () {
                        var text = normalizeLabel($(this).text());
                        return text.indexOf('phonenumber') !== -1
                            || text.indexOf('phone') !== -1
                            || text.indexOf('تلفن') !== -1
                            || text.indexOf('موبایل') !== -1;
                    }).first();
                }
                if (!$anchorDt || !$anchorDt.length) {
                    $anchorDt = $col.find('dt.lead-field-heading').filter(function () {
                        var text = normalizeLabel($(this).text());
                        return text.indexOf('company') !== -1 || text.indexOf('شرکت') !== -1;
                    }).first();
                }
                if (!$anchorDt.length) {
                    return;
                }
                $existing = $('<dt class="lead-field-heading tw-font-normal tw-text-neutral-500"></dt>')
                    .attr('data-siba-profile', key)
                    .text(label);
                var $dd = $('<dd class="tw-text-neutral-900 tw-mt-1"></dd>')
                    .attr('data-siba-profile-value', key);
                $anchorDt.next('dd').after($dd).after($existing);
            }
            $existing.text(label);
            var $value = $col.find('[data-siba-profile-value="' + key + '"]');
            if (key === 'phonenumber2' && value) {
                $value.html($('<a>', { href: 'tel:' + value, text: value }));
            } else {
                $value.text(value || '—');
            }
        }

        ensureViewField('national_code', labels.nationalCode, nationalCode);
        ensureViewField('phonenumber2', labels.phonenumber2, phone2, true);
        ensureViewField('birth_date', labels.birthDate, birthDate);
        ensureViewField('job_group', labels.jobGroup, jobGroupName);
        var subgroupName = seed ? (seed.job_sub_group_name || '') : ($modal.find('#siba_lead_job_sub_group_id option:selected').text() || '');
        ensureViewField('job_sub_group','زیرگروه شغلی',subgroupName);
    }

    function ensureLeadBirthDateField($form, seed) {
        var $existing = $form.find('#siba_lead_birth_date');
        if ($existing.length) {
            $existing
                .removeClass('datepicker datetimepicker xdsoft_input')
                .addClass('siba-lead-birth-datepicker')
                .attr('autocomplete', 'off');
            return $existing;
        }

        var labels = getProfileLabels();
        var $nationalGroup = $form.find('#siba_lead_national_code').closest('.form-group');
        var $birthGroup = $('<div class="form-group siba-lead-profile-birth-date"></div>');
        $birthGroup.append('<label class="control-label">' + labels.birthDate + '</label>');
        var $birthInput = $('<input>', {
            type: 'text',
            id: 'siba_lead_birth_date',
            name: 'birth_date',
            class: 'form-control siba-lead-birth-datepicker',
            value: seed ? (seed.birth_date || '') : ''
        }).attr('autocomplete', 'off');
        $birthGroup.append($birthInput);

        if ($nationalGroup.length) {
            $birthGroup.insertAfter($nationalGroup);
        } else {
            var $companyGroup = $form.find('input[name="company"]').closest('.form-group');
            if ($companyGroup.length) {
                $birthGroup.insertAfter($companyGroup);
            } else {
                $form.find('.col-md-6').first().append($birthGroup);
            }
        }

        return $birthInput;
    }

    function toLatinDigits(value) {
        return String(value || '').replace(/[۰-۹]/g, function (d) {
            return String('۰۱۲۳۴۵۶۷۸۹'.indexOf(d));
        }).replace(/[٠-٩]/g, function (d) {
            return String('٠١٢٣٤٥٦٧٨٩'.indexOf(d));
        });
    }

    function isJalaliYmd(value) {
        var m = toLatinDigits(value).trim().match(/^(\d{4})[\/\-](\d{1,2})[\/\-](\d{1,2})/);
        if (!m) {
            return false;
        }
        var y = parseInt(m[1], 10);
        return y >= 1200 && y < 1600;
    }

    function destroyLeadBirthPerfexPicker($input) {
        try {
            if (typeof $input.datetimepicker === 'function') {
                $input.datetimepicker('destroy');
            }
        } catch (e) { /* ignore */ }
        $input
            .removeClass('datepicker datetimepicker xdsoft_input')
            .off('.xdsoft')
            .removeData('xdsoft_datetimepicker')
            .removeAttr('data-xdsoft-datetimepicker');
        $input.parents('.form-group').find('.calendar-icon').off('click');
    }

    function destroyLeadBirthPersianPicker($input) {
        var instance = $input.data('sibaPd') || $input.data('datepicker');
        if (instance && typeof instance.destroy === 'function') {
            try { instance.destroy(); } catch (e) { /* ignore */ }
        }
        $input.removeData('sibaPd').removeData('datepicker').removeData('sibaJalaliInit');
        $input.off('.pwt').removeClass('pwt-datepicker-input-element');
    }

    function initLeadBirthDatePicker($input, attempt) {
        if (!$input || !$input.length) {
            return;
        }
        if (typeof $.fn.persianDatepicker !== 'function') {
            attempt = attempt || 0;
            if (attempt < 20) {
                setTimeout(function () {
                    initLeadBirthDatePicker($input, attempt + 1);
                }, 100);
            }
            return;
        }

        destroyLeadBirthPerfexPicker($input);
        destroyLeadBirthPersianPicker($input);

        var raw = toLatinDigits($input.val()).trim();
        var hasValue = !!raw;
        var valueType = 'persian';
        var display = raw.replace(/-/g, '/');

        if (hasValue && isJalaliYmd(display)) {
            valueType = 'persian';
        } else if (hasValue) {
            // Gregorian SQL/view → let library convert into Jalali calendar
            valueType = 'gregorian';
        }

        if (hasValue && display) {
            $input.val(display);
            $input.attr('value', display);
        }

        $input.attr('autocomplete', 'off');
        var pd = $input.persianDatepicker({
            format: 'YYYY/MM/DD',
            initialValue: hasValue,
            initialValueType: valueType,
            calendarType: 'persian',
            calendar: { persian: { leapYearMode: 'astronomical' } },
            autoClose: true,
            observer: false,
            persianDigit: false,
            toolbox: { calendarSwitch: { enabled: false } }
        });
        $input.data('sibaPd', pd);
        $input.data('sibaJalaliInit', true);
    }

    function injectLeadProfileFields($modal) {
        var $form = $modal.find('#lead_form');
        if (!$form.length || !canInitLeadLocationFields($modal)) {
            return;
        }

        if ($form.find('#siba_lead_national_code').length) {
            ensureLeadBirthDateField($form, window.sibaLeadProfileSeed || null);
            ensureLeadPhone2Field($form, window.sibaLeadProfileSeed || null);
            refreshLeadProfilePickers($modal);
            updateLeadProfileView($modal);
            return;
        }

        var labels = getProfileLabels();
        var seed = window.sibaLeadProfileSeed || null;
        var $titleGroup = $form.find('input[name="title"]').closest('.form-group');
        var $companyGroup = $form.find('input[name="company"]').closest('.form-group');

        if ($titleGroup.length) {
            $titleGroup.addClass('siba-hide-lead-field').hide();
            $titleGroup.find('input[name="title"]').prop('disabled', false);
        }

        var $positionGroup = $('<div class="form-group siba-lead-profile-position"></div>');
        $positionGroup.append('<label class="control-label">' + labels.position + '</label>');
        var $positionSelect = $('<select>', {
            id: 'siba_lead_position_id',
            name: 'position_id',
            class: 'form-control selectpicker',
            'data-none-selected-text': labels.select
        });
        $positionSelect.html(buildPositionOptions(seed ? seed.position_id : ''));
        $positionGroup.append($positionSelect);

        if ($titleGroup.length) {
            $positionGroup.insertAfter($titleGroup);
        } else if ($form.find('input[name="name"]').length) {
            $positionGroup.insertAfter($form.find('input[name="name"]').closest('.form-group'));
        }

        ensureLeadPhone2Field($form, seed);

        var $nationalGroup = $('<div class="form-group siba-lead-profile-national-code"></div>');
        $nationalGroup.append('<label class="control-label">' + labels.nationalCode + '</label>');
        var $nationalInput = $('<input>', {
            type: 'text',
            id: 'siba_lead_national_code',
            name: 'national_code',
            class: 'form-control',
            maxlength: 20,
            value: seed ? (seed.national_code || '') : ''
        });
        $nationalGroup.append($nationalInput);

        var $birthGroup = $('<div class="form-group siba-lead-profile-birth-date"></div>');
        $birthGroup.append('<label class="control-label">' + labels.birthDate + '</label>');
        var $birthInput = $('<input>', {
            type: 'text',
            id: 'siba_lead_birth_date',
            name: 'birth_date',
            class: 'form-control siba-lead-birth-datepicker',
            value: seed ? (seed.birth_date || '') : ''
        }).attr('autocomplete', 'off');
        $birthGroup.append($birthInput);

        var $jobGroupWrap = $('<div class="form-group siba-lead-profile-job-group"></div>');
        $jobGroupWrap.append('<label class="control-label">' + labels.jobGroup + '</label>');
        var $jobGroupSelect = $('<select>', {
            id: 'siba_lead_job_group_id',
            name: 'job_group_id',
            class: 'form-control selectpicker',
            'data-none-selected-text': labels.select
        });
        $jobGroupSelect.html(buildJobGroupOptions(seed ? seed.job_group_id : ''));
        $jobGroupWrap.append($jobGroupSelect);
        var $subWrap = $('<div class="form-group siba-lead-profile-job-sub-group"></div>');
        $subWrap.append($('<label>', {class:'control-label',for:'siba_lead_job_sub_group_id',text:'زیرگروه شغلی'}));
        var $subSelect = $('<select>', {id:'siba_lead_job_sub_group_id',name:'job_sub_group_id',class:'form-control selectpicker','data-live-search':'true'});
        $subWrap.append($subSelect);
        function refreshSubgroups(preserve){
            var group = String($jobGroupSelect.val() || ''), old = preserve || $subSelect.val() || '';
            $subSelect.empty().append($('<option>', {value:'',text:group?'انتخاب زیرگروه شغلی':'ابتدا گروه شغلی را انتخاب کنید'}));
            (window.sibaLeadJobSubGroups || []).forEach(function(row){if(String(row.siba_job_group_id)!==group)return;if(Number(row.siba_job_sub_group_status)!==1&&String(row.siba_job_sub_group_id)!==String(old))return;$subSelect.append($('<option>',{value:row.siba_job_sub_group_id,text:row.siba_job_sub_group_name}));});
            if(old&&$subSelect.find('option').filter(function(){return this.value===String(old);}).length)$subSelect.val(String(old));
            if($subSelect.parent().hasClass('bootstrap-select'))$subSelect.selectpicker('refresh');
        }
        refreshSubgroups(seed ? seed.job_sub_group_id : '');


        if ($companyGroup.length) {
            $nationalGroup.insertAfter($companyGroup);
            $birthGroup.insertAfter($nationalGroup);
            $jobGroupWrap.insertAfter($birthGroup);
        } else {
            $form.find('.col-md-6').first()
                .append($nationalGroup)
                .append($birthGroup)
                .append($jobGroupWrap);
        }

        $subWrap.insertAfter($jobGroupWrap);
        mountLocationSelectpicker($subSelect);
        mountLocationSelectpicker($positionSelect);
        mountLocationSelectpicker($jobGroupSelect);

        $positionSelect.on('changed.bs.select.sibaProfile', function () {
            syncLeadProfileTitle($form);
            updateLeadProfileView($modal);
        });

        $jobGroupSelect.on('changed.bs.select.sibaProfile change.sibaSubGroup', function () {
            refreshSubgroups();
            updateLeadProfileView($modal);
        });
        $subSelect.on('changed.bs.select.sibaProfile change.sibaProfile', function(){updateLeadProfileView($modal);});

        $nationalInput.on('input.sibaProfile change.sibaProfile', function () {
            updateLeadProfileView($modal);
        });

        $birthInput.on('change.sibaProfile blur.sibaProfile', function () {
            updateLeadProfileView($modal);
        });

        $form.off('submit.sibaProfile').on('submit.sibaProfile', function () {
            syncLeadProfileTitle($form);
        });

        refreshLeadProfilePickers($modal);
        updateLeadProfileView($modal);
    }

    function refreshLeadProfilePickers($modal) {
        var $form = $modal.find('#lead_form');
        if (!$form.length) {
            return;
        }

        var seed = window.sibaLeadProfileSeed || null;
        var $position = $form.find('#siba_lead_position_id');
        var $jobGroup = $form.find('#siba_lead_job_group_id');
        var $national = $form.find('#siba_lead_national_code');
        var $phone2 = ensureLeadPhone2Field($form, seed);
        var $birth = ensureLeadBirthDateField($form, seed);

        if (!$position.length) {
            return;
        }

        if (seed) {
            if (!$national.val() && seed.national_code) {
                $national.val(seed.national_code);
            }
            if ($phone2.length && !$phone2.val() && seed.phonenumber2) {
                $phone2.val(seed.phonenumber2);
            }
            if ($birth.length && !$birth.val() && seed.birth_date) {
                $birth.val(seed.birth_date);
            }
            if (!$position.val() && seed.position_id) {
                $position.selectpicker('val', String(seed.position_id));
            }
            if (!$jobGroup.val() && seed.job_group_id) {
                $jobGroup.selectpicker('val', String(seed.job_group_id));
            }
        }

        mountLocationSelectpicker($position);
        mountLocationSelectpicker($jobGroup);
        initLeadBirthDatePicker($birth);
        syncLeadProfileTitle($form);
    }

    function shouldApplyDefaultCountry() {
        return $('.siba-leads-kan-ban').length > 0
            && window.sibaLeadsDefaultCountryId > 0;
    }

    function applyDefaultCountry($modal) {
        if (!shouldApplyDefaultCountry()) {
            return;
        }

        var $form = $modal.find('#lead_form');
        if (!$form.length) {
            return;
        }

        var leadId = $form.find('input[name="leadid"]').val();
        if (leadId) {
            return;
        }

        var $hiddenCountry = $form.find('input[data-siba-default-country]');
        if ($hiddenCountry.length) {
            $hiddenCountry.val(String(window.sibaLeadsDefaultCountryId));
            return;
        }

        var $country = $form.find('select[name="country"], #country');
        if (!$country.length) {
            return;
        }

        $country.selectpicker('val', String(window.sibaLeadsDefaultCountryId));
        $country.selectpicker('refresh');
    }

    function hideEmptyProfileDashes($modal) {
        $modal.find('#leadViewWrapper dd').each(function () {
            var $dd = $(this);
            if ($dd.hasClass('siba-hide-lead-field')) {
                return;
            }

            var text = $dd.text().replace(/\s+/g, ' ').trim();
            var hasInteractive = $dd.find('a, .label, .tags-labels, img, input, select, button').length > 0;

            if (!hasInteractive && (text === '-' || text === '—' || text === '')) {
                $dd.addClass('siba-empty-field');
                $dd.prev('dt').addClass('siba-empty-field');
            }
        });
    }

    function getLeadPipelineSeed() {
        return window.sibaLeadPipelineSeed && typeof window.sibaLeadPipelineSeed === 'object'
            ? window.sibaLeadPipelineSeed
            : null;
    }

    function getPipelineTagNameSet() {
        var seed = getLeadPipelineSeed();
        var names = seed && Array.isArray(seed.pipeline_tag_names) ? seed.pipeline_tag_names : [];
        var set = {};
        names.forEach(function (name) {
            var key = String(name || '').trim().toLowerCase();
            if (key) {
                set[key] = true;
            }
        });
        return set;
    }

    function filterOutPipelineTagNames(list) {
        var blocked = getPipelineTagNameSet();
        return (Array.isArray(list) ? list : []).filter(function (name) {
            var key = String(name || '').trim().toLowerCase();
            return key && !blocked[key];
        });
    }

    function syncLeadPipelineStatusOptions($modal, statusIds) {
        var $status = $modal.find('select[name="status"], #status');
        if (!$status.length || !Array.isArray(statusIds) || !statusIds.length) {
            return;
        }
        var allowed = {};
        statusIds.forEach(function (id) {
            allowed[String(id)] = true;
        });
        var current = String(getSelectpickerValue($status) || '');
        if (!allowed[current]) {
            $status.selectpicker('val', String(statusIds[0]));
            $status.selectpicker('refresh');
        }
    }

    function updateLeadPipelineView($modal) {
        var seed = getLeadPipelineSeed();
        if (!seed || !Array.isArray(seed.pipelines) || !seed.pipelines.length) {
            return;
        }
        var labels = seed.labels || {};
        var $col = $modal.find('.lead-information-col').first();
        if (!$col.length) {
            return;
        }

        var selectedId = String(seed.selected_tag_id || '');
        var $select = $modal.find('#siba_lead_pipeline_tag');
        if ($select.length) {
            selectedId = String(getSelectpickerValue($select) || selectedId);
        }
        var selectedName = seed.selected_name || '';
        seed.pipelines.forEach(function (pipe) {
            if (String(pipe.tag_id) === selectedId) {
                selectedName = pipe.name || pipe.tag_name || selectedName;
            }
        });

        var $tagsDt = $col.find('dt.lead-field-heading').filter(function () {
            var text = normalizeLabel($(this).text());
            return text.indexOf('tag') !== -1 || text.indexOf('برچسب') !== -1;
        }).first();

        var $pipelineDt = $col.find('dt[data-siba-pipeline="1"]');
        if (!$pipelineDt.length && $tagsDt.length) {
            $pipelineDt = $('<dt class="lead-field-heading tw-font-normal tw-text-neutral-500" data-siba-pipeline="1"></dt>');
            var $pipelineDd = $('<dd class="tw-text-neutral-900 tw-mt-1 mbot10" data-siba-pipeline-value="1"></dd>');
            $pipelineDt.insertBefore($tagsDt);
            $pipelineDd.insertAfter($pipelineDt);
        }
        if ($pipelineDt.length) {
            $pipelineDt.text(labels.pipeline || 'Pipeline');
            $col.find('[data-siba-pipeline-value="1"]').text(selectedName || '—');
        }

        // Hide pipeline tag chips from the general tags view list.
        var blocked = getPipelineTagNameSet();
        $col.find('.tags-labels .label-tag, .tags-labels .tag').each(function () {
            var label = $.trim($(this).text() || '').toLowerCase();
            if (blocked[label]) {
                $(this).addClass('siba-hide-lead-field').hide();
            }
        });
    }

    function injectLeadPipelineSelect($modal) {
        var seed = getLeadPipelineSeed();
        var $form = $modal.find('#lead_form');
        if (!$form.length || !seed || !Array.isArray(seed.pipelines) || !seed.pipelines.length) {
            return;
        }
        if (!canInitLeadLocationFields($modal)) {
            updateLeadPipelineView($modal);
            return;
        }

        var labels = seed.labels || {};
        var $tagsWrap = $form.find('#inputTagsWrapper').closest('.col-md-12');
        if (!$tagsWrap.length) {
            $tagsWrap = $form.find('#inputTagsWrapper').parent();
        }

        var $existing = $form.find('#siba_lead_pipeline_tag');
        if ($existing.length) {
            if (seed.selected_tag_id) {
                $existing.selectpicker('val', String(seed.selected_tag_id));
                $existing.selectpicker('refresh');
            }
            updateLeadPipelineView($modal);
            return;
        }

        var $group = $('<div class="col-md-12 siba-lead-pipeline-select"></div>');
        var $formGroup = $('<div class="form-group"></div>');
        $formGroup.append(
            $('<label class="control-label" for="siba_lead_pipeline_tag"></label>')
                .html('<i class="fa fa-columns" aria-hidden="true"></i> ' + (labels.pipeline || 'Pipeline'))
        );
        var $select = $('<select>', {
            id: 'siba_lead_pipeline_tag',
            name: 'siba_pipeline_tag',
            class: 'form-control selectpicker',
            'data-width': '100%',
            'data-none-selected-text': labels.select || ''
        });
        seed.pipelines.forEach(function (pipe) {
            var tagId = String(pipe.tag_id || '');
            if (!tagId) {
                return;
            }
            var $opt = $('<option></option>')
                .attr('value', tagId)
                .text(pipe.name || pipe.tag_name || tagId);
            if (String(seed.selected_tag_id || '') === tagId) {
                $opt.prop('selected', true);
            }
            $select.append($opt);
        });
        $formGroup.append($select);
        $group.append($formGroup);

        if ($tagsWrap.length) {
            $group.insertBefore($tagsWrap);
        } else {
            $form.prepend($group);
        }

        mountLocationSelectpicker($select);
        $select.on('changed.bs.select.sibaPipeline', function () {
            var tagId = String(getSelectpickerValue($select) || '');
            var match = null;
            seed.pipelines.forEach(function (pipe) {
                if (String(pipe.tag_id) === tagId) {
                    match = pipe;
                }
            });
            if (match && Array.isArray(match.status_ids)) {
                syncLeadPipelineStatusOptions($modal, match.status_ids);
            }
            if (seed) {
                seed.selected_tag_id = parseInt(tagId, 10) || 0;
                seed.selected_name = match ? (match.name || match.tag_name || '') : '';
            }
            updateLeadPipelineView($modal);
        });

        updateLeadPipelineView($modal);
    }

    function restrictLeadModalTagsToExisting($modal) {
        $modal = $modal && $modal.length ? $modal : $('#lead-modal');
        var $input = $modal.find('#inputTagsWrapper input.tagsinput, #inputTagsWrapper #tags');
        if (!$input.length || typeof $input.tagit !== 'function') {
            return;
        }

        var available = (typeof app !== 'undefined' && Array.isArray(app.available_tags))
            ? app.available_tags.slice()
            : [];
        var availableIds = (typeof app !== 'undefined' && Array.isArray(app.available_tags_ids))
            ? app.available_tags_ids.slice()
            : [];

        // Keep pipeline tags out of the general tags field.
        var blocked = getPipelineTagNameSet();
        if (Object.keys(blocked).length) {
            var filteredTags = [];
            var filteredIds = [];
            available.forEach(function (name, idx) {
                var key = String(name || '').trim().toLowerCase();
                if (!blocked[key]) {
                    filteredTags.push(name);
                    filteredIds.push(availableIds[idx]);
                }
            });
            available = filteredTags;
            availableIds = filteredIds;
        }

        var currentTags = [];
        try {
            if ($input.data('ui-tagit')) {
                currentTags = $input.tagit('assignedTags') || [];
            }
        } catch (eRead) { /* ignore */ }
        if (!currentTags.length) {
            currentTags = String($input.val() || '').split(',');
        }
        currentTags = filterOutPipelineTagNames(currentTags);

        try {
            if ($input.data('ui-tagit')) {
                $input.tagit('destroy');
            }
        } catch (e) { /* ignore */ }

        $input.val(currentTags.join(','));

        var availableLower = available.map(function (t) {
            return String(t).toLowerCase();
        });

        $input.tagit({
            availableTags: available,
            allowSpaces: true,
            animate: false,
            placeholderText: (typeof app !== 'undefined' && app.lang && app.lang.tag) ? app.lang.tag : '',
            showAutocompleteOnFocus: true,
            caseSensitive: false,
            autocomplete: {
                appendTo: '#inputTagsWrapper'
            },
            beforeTagAdded: function (event, ui) {
                if (ui.duringInitialization) {
                    var initLabel = $.trim(ui.tagLabel || '').toLowerCase();
                    if (blocked[initLabel]) {
                        return false;
                    }
                    return true;
                }
                var label = $.trim(ui.tagLabel || '');
                if (blocked[label.toLowerCase()]) {
                    return false;
                }
                if (availableLower.indexOf(label.toLowerCase()) === -1) {
                    if (typeof alert_float === 'function') {
                        alert_float('warning', window.sibaLeadsTagMustExist || 'Use an existing tag from the list.');
                    }
                    return false;
                }
                return true;
            },
            afterTagAdded: function (event, ui) {
                var label = $.trim($(ui.tag).find('.tagit-label').text());
                var tagIndexAvailable = availableLower.indexOf(label.toLowerCase());
                if (tagIndexAvailable > -1) {
                    var _tagId = availableIds[tagIndexAvailable];
                    if (_tagId) {
                        $(ui.tag).addClass('tag-id-' + _tagId);
                    }
                }
                if (typeof showHideTagsPlaceholder === 'function') {
                    showHideTagsPlaceholder($(this));
                }
            },
            afterTagRemoved: function () {
                if (typeof showHideTagsPlaceholder === 'function') {
                    showHideTagsPlaceholder($(this));
                }
            }
        });
    }

    function enhanceLeadModal() {
        var $modal = $('#lead-modal');
        if (!$modal.length || !$modal.find('.modal-content .data, .lead-wrapper, .modal-header').length) {
            // content may be directly inside .modal-content.data
        }

        if (!$modal.find('.lead-wrapper, #lead_form, .modal-header').length) {
            return;
        }

        $modal.addClass('siba-lead-modal-ready');
        // Soft policy: don't block admin form on duplicate email/phone (Perfex unique remote rules).
        if (Array.isArray(window.leadUniqueValidationFields)) {
            window.leadUniqueValidationFields = window.leadUniqueValidationFields.filter(function (f) {
                return f !== 'email' && f !== 'phonenumber';
            });
        }
        var $form = $modal.find('#lead_form');
        if ($form.length && typeof $form.find === 'function') {
            ['email', 'phonenumber'].forEach(function (field) {
                var $el = $form.find('input[name="' + field + '"]');
                if ($el.length && typeof $el.rules === 'function') {
                    try { $el.rules('remove', 'remote'); } catch (e) { /* ignore */ }
                }
            });
        }
        hideLeadProfileFields($modal);
        fixLeadModalStatusSourceFields($modal);
        replaceLeadLocationFields($modal);
        injectLeadProfileFields($modal);
        injectLeadFormMeta($modal);
        applyDefaultCountry($modal);
        updateLeadProfileView($modal);
        hideEmptyProfileDashes($modal);
        bindLeadPhoneUnique($modal);
        ensureLeadModalSelectsEnabled($modal);
        markLeadOrderRequiredFields($modal);
        applyFinanceCompletionMode($modal);
        injectLeadPipelineSelect($modal);
        restrictLeadModalTagsToExisting($modal);
        updateLeadPipelineView($modal);

        // Proposals not used for now — hide tab + pane.
        $modal.find('a[href="#tab_proposals_leads"]').closest('li').addClass('siba-hide-lead-field');
        $modal.find('#tab_proposals_leads').addClass('siba-hide-lead-field');
    }

    function getLeadModalLeadId($modal) {
        $modal = $modal && $modal.length ? $modal : $('#lead-modal');
        var leadId = String($modal.find('input[name="leadid"]').val() || '').trim();
        if (leadId) {
            return leadId;
        }

        var action = String($modal.find('#lead_form').attr('action') || '');
        var match = action.match(/leads\/lead\/(\d+)/i);
        return match ? match[1] : '';
    }

    function ensureLeadIdInForm($modal) {
        // Intentionally empty: lead id must not be posted on save (not a tblleads column).
    }

    function bindLeadPhoneUnique($modal) {
        var $form = $modal.find('#lead_form');
        var $phone = $form.find('input[name="phonenumber"]');
        if (!$form.length || !$phone.length) {
            return;
        }

        // Soft policy: never block save on duplicate phone — show a warning only.
        if (typeof $phone.rules === 'function') {
            try {
                $phone.rules('remove', 'remote');
            } catch (e) {
                // ignore
            }
        }

        var $warn = $modal.find('.siba-lead-phone-warning');
        if (!$warn.length) {
            $warn = $('<div class="siba-lead-phone-warning" role="status"></div>');
            $phone.closest('.form-group, .input-group, td, .form-input-wrap').first().after($warn);
            if (!$warn.parent().length) {
                $phone.after($warn);
            }
        }

        if ($phone.data('sibaPhoneWarnBound')) {
            return;
        }
        $phone.data('sibaPhoneWarnBound', true);

        var timer = null;
        function refreshPhoneWarning() {
            var phone = String($phone.val() || '').trim();
            if (!phone) {
                $warn.removeClass('is-visible').empty();
                return;
            }
            $.post(admin_url + 'siba_leads/validate_phone', {
                phonenumber: phone,
                lead_id: getLeadModalLeadId($modal)
            }).done(function (res) {
                var data = res;
                if (typeof res === 'string') {
                    try { data = JSON.parse(res); } catch (e) { data = {}; }
                }
                // Legacy bool true/false from older endpoint
                if (data === true || data === false) {
                    data = { available: !!data, is_duplicate: !data };
                }
                if (data && data.is_duplicate) {
                    var msg = data.message || window.sibaLeadsDuplicatePhoneWarning || window.sibaLeadsDuplicatePhone || '';
                    var html = $('<div/>').text(msg).html();
                    if (data.existing_id) {
                        html += ' <a href="#" data-siba-open-lead="' + parseInt(data.existing_id, 10) + '">#' +
                            parseInt(data.existing_id, 10) + '</a>';
                    }
                    $warn.html(html).addClass('is-visible');
                } else {
                    $warn.removeClass('is-visible').empty();
                }
            });
        }

        $phone.on('blur.sibaPhoneWarn change.sibaPhoneWarn', function () {
            clearTimeout(timer);
            timer = setTimeout(refreshPhoneWarning, 150);
        });
        $phone.on('keyup.sibaPhoneWarn', function () {
            clearTimeout(timer);
            timer = setTimeout(refreshPhoneWarning, 450);
        });

        $modal.off('click.sibaPhoneWarn', '[data-siba-open-lead]').on('click.sibaPhoneWarn', '[data-siba-open-lead]', function (e) {
            e.preventDefault();
            var id = parseInt($(this).attr('data-siba-open-lead'), 10);
            if (id > 0 && typeof init_lead === 'function') {
                init_lead(id);
            }
        });

        refreshPhoneWarning();
    }

    $(document).on('click', '.siba-leads-kan-ban .new-lead-from-status', function () {
        var status_id = $(this).parents('.kan-ban-col').data('col-status-id');
        init_lead_modal_data(undefined, admin_url + 'leads/lead?status_id=' + status_id);
        $('.popover').popover('hide');
    });

    $(document).on('shown.bs.modal', '#lead-modal', function () {
        setTimeout(enhanceLeadModal, 30);
        setTimeout(function () {
            fixLeadModalStatusSourceFields($('#lead-modal'));
        }, 200);
    });

    $(document).on('click', '#lead-modal [lead-edit]', function () {
        var retries = [50, 150, 350];
        retries.forEach(function (delay) {
            setTimeout(function () {
                var $modal = $('#lead-modal');
                if (!isLeadEditPanelOpen($modal)) {
                    return;
                }
                enhanceLeadModal();
                fixLeadModalStatusSourceFields($modal);
            }, delay);
        });
    });

    $(document).on('hidden.bs.modal', '#lead-modal', function () {
        window.sibaLeadLocationSeed = null;
        window.sibaLeadProfileSeed = null;
        window.sibaLeadFormMetaSeed = null;
        window.sibaLeadPipelineSeed = null;
        cleanupLocationPickerArtifacts();
    });

    function isLeadRelatedTask($scope) {
        var $root = $scope && $scope.length ? $scope : $(document);
        var relType = (
            $root.find('#rel_type').val()
            || $root.find('select[name="rel_type"]').val()
            || $root.find('input[name="rel_type"]').val()
            || ''
        ).toLowerCase();

        if (relType === 'lead') {
            return true;
        }

        // Task opened from lead modal / lead tasks list
        if ($('#lead-modal').is(':visible') && $root.closest('#_task_modal, #task-modal').length) {
            return true;
        }

        return false;
    }

    function disableTaskBillableForLeads($scope) {
        var $root = $scope && $scope.length ? $scope : $(document);
        if (!isLeadRelatedTask($root)) {
            return;
        }

        $root.find(
            '.task-add-edit-billable, .task-info-billable, .task-billable-amount, .task-hours'
        ).addClass('siba-hide-lead-field');
        $root.find('#task_is_billable, input[name="billable"]').prop('checked', false).prop('disabled', true);
        $root.find('input[name="hourly_rate"], #hourly_rate').prop('disabled', true);
    }

    function bootTaskBillableHide($scope) {
        setTimeout(function () {
            disableTaskBillableForLeads($scope);
        }, 80);
    }

    function applyLeadAssigneeToNewTask($scope) {
        var $modal = $scope && $scope.length ? $scope : $('#_task_modal');
        if (!$modal.length || $modal.hasClass('edit')) {
            return;
        }

        // Only for new task forms (assignees multi-select exists only on create).
        var $assignees = $modal.find('#assignees');
        if (!$assignees.length) {
            return;
        }

        var relType = String(
            $modal.find('#rel_type').val()
            || $modal.find('select[name="rel_type"]').val()
            || ''
        ).toLowerCase();
        var relId = parseInt($modal.find('#rel_id').val() || $modal.find('select[name="rel_id"]').val() || 0, 10);

        if (relType !== 'lead' || !relId) {
            return;
        }

        if ($modal.data('sibaLeadAssigneeAppliedFor') === relId) {
            return;
        }

        $.getJSON(admin_url + 'siba_leads/lead_assignee/' + relId)
            .done(function (res) {
                var assigned = res && res.assigned ? parseInt(res.assigned, 10) : 0;
                if (!assigned) {
                    return;
                }

                // Default to lead owner; user can still change the select.
                $assignees.selectpicker('val', [String(assigned)]);
                $modal.data('sibaLeadAssigneeAppliedFor', relId);
            });
    }

    $(document).on('shown.bs.modal', '#_task_modal', function () {
        bootTaskBillableHide($(this));
        setTimeout(function () {
            applyLeadAssigneeToNewTask($('#_task_modal'));
        }, 120);
    });

    $(document).on('shown.bs.modal', '#task-modal', function () {
        bootTaskBillableHide($(this));
    });

    $(document).on('changed.bs.select change', '#_task_modal #rel_type, #_task_modal select[name="rel_type"]', function () {
        var $modal = $(this).closest('#_task_modal');
        if (isLeadRelatedTask($modal)) {
            disableTaskBillableForLeads($modal);
        } else {
            $modal.find('.task-add-edit-billable, .task-hours').removeClass('siba-hide-lead-field');
            $modal.find('#task_is_billable, input[name="billable"], input[name="hourly_rate"], #hourly_rate')
                .prop('disabled', false);
        }
        $modal.removeData('sibaLeadAssigneeAppliedFor');
        setTimeout(function () {
            applyLeadAssigneeToNewTask($modal);
        }, 50);
    });

    $(document).on('changed.bs.select change', '#_task_modal #rel_id, #_task_modal select[name="rel_id"]', function () {
        var $modal = $(this).closest('#_task_modal');
        $modal.removeData('sibaLeadAssigneeAppliedFor');
        setTimeout(function () {
            applyLeadAssigneeToNewTask($modal);
        }, 50);
    });

    /**
     * Reload the tasks DataTable inside the open lead modal (status/priority changes).
     * Uses the table node (not a global string selector) so modal-scoped DTs refresh reliably.
     */
    function refreshLeadModalTasksTable() {
        var $modal = $('#lead-modal');
        if (!$modal.length || !$modal.is(':visible')) {
            return;
        }

        var reloaded = false;
        $modal.find('table.table-rel-tasks-leads, table#related_tasks').each(function () {
            if ($.fn.DataTable && $.fn.DataTable.isDataTable(this)) {
                try {
                    $(this).DataTable().ajax.reload(null, false);
                    reloaded = true;
                } catch (e) {
                    // ignore destroyed tables
                }
            }
        });

        if (!reloaded && typeof reload_tasks_tables === 'function') {
            try {
                reload_tasks_tables();
            } catch (e2) {
                // ignore
            }
        }

        // Close any open status/priority dropdown leftover after redraw.
        $modal.find('.dropdown.open').removeClass('open');
    }

    // Expose for core main.js if present.
    window.reload_lead_modal_tasks_table = refreshLeadModalTasksTable;

    /**
     * Apply urgency payload to a visible siba lead kanban card (orange/red/normal).
     */
    function applySibaLeadCardUrgency(payload) {
        if (!payload || !payload.success) {
            return;
        }

        var leadId = parseInt(payload.lead_id, 10) || 0;
        if (leadId < 1) {
            return;
        }

        var $card = $('#kan-ban li.siba-lead-card[data-lead-id="' + leadId + '"], #kan-ban li.lead-kan-ban[data-lead-id="' + leadId + '"]');
        if (!$card.length) {
            return;
        }

        var urgency = String(payload.card_urgency || '');
        var taskDue = String(payload.task_due_status || '');
        var reminderDue = String(payload.reminder_due_status || '');

        $card
            .removeClass('has-today-reminder has-overdue-reminder')
            .attr('data-urgency', urgency)
            .attr('data-task-due', taskDue)
            .attr('data-reminder-due', reminderDue);

        if (urgency === 'overdue') {
            $card.addClass('has-overdue-reminder');
        } else if (urgency === 'today') {
            $card.addClass('has-today-reminder');
        }

        // Keep the task-due badge in sync with recomputed counts.
        var $taskBadge = $card.find('[data-siba-urgency-badge="task"]');
        var taskCount = parseInt(payload.task_due_count, 10) || 0;
        if (taskDue === 'today' || taskDue === 'overdue') {
            var badgeClass = taskDue === 'overdue'
                ? 'siba-lead-card__badge--reminder-overdue'
                : 'siba-lead-card__badge--reminder-today';
            var badgeText = payload.task_badge_text || '';
            var badgeTip = payload.task_badge_tooltip || '';
            if (!$taskBadge.length) {
                $taskBadge = $('<span class="siba-lead-card__badge w-100" data-siba-urgency-badge="task" data-toggle="tooltip">'
                    + '<i class="fa-regular fa-calendar-check"></i> '
                    + '<span class="siba-lead-card__badge-text"></span></span>');
                var $header = $card.find('.siba-lead-card__header').first();
                if ($header.length) {
                    $header.after($taskBadge);
                } else {
                    $card.find('.siba-lead-card__body, .lead-body').first().prepend($taskBadge);
                }
            }
            $taskBadge
                .removeClass('siba-lead-card__badge--reminder-today siba-lead-card__badge--reminder-overdue')
                .addClass(badgeClass)
                .attr('data-original-title', badgeTip)
                .attr('title', badgeTip);
            $taskBadge.find('.siba-lead-card__badge-text').text(badgeText);
            if (typeof $taskBadge.tooltip === 'function') {
                try {
                    $taskBadge.tooltip('fix');
                    $taskBadge.tooltip();
                } catch (eTip) {
                    // ignore
                }
            }
        } else if ($taskBadge.length) {
            if (typeof $taskBadge.tooltip === 'function') {
                try {
                    $taskBadge.tooltip('destroy');
                } catch (eDestroy) {
                    // ignore
                }
            }
            $taskBadge.remove();
        }

        // Respect active urgency filter: hide cards that no longer match.
        var filter = String($('#siba_leads_urgency').val() || '');
        if (filter && !sibaLeadCardMatchesUrgencyFilter($card, filter, payload)) {
            $card.fadeOut(180, function () {
                $(this).remove();
                if (typeof check_kanban_empty_col === 'function') {
                    check_kanban_empty_col('[data-lead-id]');
                }
            });
        }
    }

    function sibaLeadCardMatchesUrgencyFilter($card, filter, payload) {
        filter = String(filter || '');
        if (!filter || filter === 'all') {
            return true;
        }

        var urgency = String((payload && payload.card_urgency) || $card.attr('data-urgency') || '');
        var taskDue = String((payload && payload.task_due_status) || $card.attr('data-task-due') || '');
        var reminderDue = String((payload && payload.reminder_due_status) || $card.attr('data-reminder-due') || '');
        var myTasks = parseInt((payload && payload.my_active_tasks) || $card.attr('data-my-tasks') || 0, 10) || 0;

        if (filter === 'today') {
            return urgency === 'today';
        }
        if (filter === 'overdue') {
            return urgency === 'overdue';
        }
        if (filter === 'due') {
            return urgency === 'today' || urgency === 'overdue';
        }
        if (filter === 'task_due') {
            return taskDue === 'today' || taskDue === 'overdue';
        }
        if (filter === 'reminder_due') {
            return reminderDue === 'today' || reminderDue === 'overdue';
        }
        if (filter === 'my_tasks') {
            return myTasks > 0 || $card.hasClass('has-my-active-task') || $card.attr('data-my-tasks') === '1';
        }

        return true;
    }

    /**
     * After a related task due date/status change, refresh the lead card on the board.
     */
    function refreshSibaLeadCardUrgencyFromTask(relType, relId) {
        if (String(relType) !== 'lead') {
            return;
        }
        relId = parseInt(relId, 10) || 0;
        if (relId < 1) {
            return;
        }
        // Only when the siba/leads kanban is on screen.
        if (!$('#kan-ban li.siba-lead-card, #kan-ban .siba-leads-kan-ban, .siba-leads-kan-ban').length
            && !$('#kan-ban li[data-lead-id="' + relId + '"]').length) {
            return;
        }

        $.getJSON(admin_url + 'siba_leads/kanban_card_urgency/' + relId)
            .done(function (payload) {
                applySibaLeadCardUrgency(payload);
            });
    }

    window.siba_leads_refresh_card_urgency = refreshSibaLeadCardUrgencyFromTask;
    window.siba_leads_apply_card_urgency = applySibaLeadCardUrgency;

    $(document).ajaxComplete(function (event, xhr, settings) {
        if (!settings || !settings.url) {
            return;
        }

        if (settings.url.indexOf('leads/lead') !== -1) {
            setTimeout(enhanceLeadModal, 40);
        }

        if (settings.url.indexOf('tasks/task') !== -1
            || settings.url.indexOf('tasks/get_task_data') !== -1
            || settings.url.indexOf('get_task_data') !== -1) {
            bootTaskBillableHide($('#_task_modal'));
            bootTaskBillableHide($('#task-modal'));
            setTimeout(function () {
                applyLeadAssigneeToNewTask($('#_task_modal'));
            }, 150);
        }

        // Completing / reopening a task can clear or restore due-today/overdue highlight.
        // (Inline due-date edits are handled from main.js via siba_leads_refresh_card_urgency.)
        if ((settings.url.indexOf('tasks/mark_as') !== -1
                || settings.url.indexOf('tasks/unmark_complete') !== -1)
            && xhr
            && xhr.status >= 200
            && xhr.status < 300) {
            var $taskHdr = $('#task-modal .task-single-header');
            if ($taskHdr.length) {
                refreshSibaLeadCardUrgencyFromTask(
                    $taskHdr.attr('data-rel-type'),
                    $taskHdr.attr('data-rel-id')
                );
            }
        }

        // Clear stuck Perfex .dt-loader after task assignee/status AJAX (job can succeed while overlay remains).
        if (settings.url.indexOf('tasks/mark_as') !== -1
            || settings.url.indexOf('tasks/unmark_complete') !== -1
            || settings.url.indexOf('tasks/change_priority') !== -1
            || settings.url.indexOf('tasks/add_task_assignees') !== -1
            || settings.url.indexOf('tasks/add_task_followers') !== -1
            || settings.url.indexOf('tasks/remove_assignee') !== -1
            || settings.url.indexOf('tasks/remove_follower') !== -1) {
            $("body").find(".dt-loader").remove();
            if (typeof init_selectpicker === 'function' && $('#task-modal').is(':visible')) {
                init_selectpicker();
            }
            // Lead modal tasks grid: status/priority changes must redraw without a full page refresh.
            if ($('#lead-modal').is(':visible')
                && xhr
                && xhr.status >= 200
                && xhr.status < 300
                && (settings.url.indexOf('tasks/mark_as') !== -1
                    || settings.url.indexOf('tasks/unmark_complete') !== -1
                    || settings.url.indexOf('tasks/change_priority') !== -1)) {
                setTimeout(function () {
                    refreshLeadModalTasksTable();
                }, 50);
            }
        }
    });

    $(document).ajaxError(function (event, xhr, settings) {
        if (!settings || !settings.url) {
            return;
        }
        if (settings.url.indexOf('tasks/mark_as') !== -1
            || settings.url.indexOf('tasks/add_task_assignees') !== -1
            || settings.url.indexOf('tasks/add_task_followers') !== -1) {
            $("body").find(".dt-loader").remove();
        }
    });

    function syncLeadFormBeforeSave($modal) {
        $modal = $modal && $modal.length ? $modal : $('#lead-modal');
        var $form = $modal.find('#lead_form');
        if (!$form.length) {
            return;
        }

        ensureLeadIdInForm($modal);

        $form.find('input[name="leadid"], input[name="lead_id"]').remove();

        $form.find('select.selectpicker').each(function () {
            var $select = $(this);
            if (!$select.parent().hasClass('bootstrap-select')) {
                return;
            }
            var val = $select.selectpicker('val');
            if (val === null || val === undefined) {
                return;
            }
            $select.val(val);
        });

        syncLeadLocationHiddenFields($modal);
        syncLeadProfileTitle($form);

        $form.find('#siba_lead_province_id, #siba_lead_city_id').each(function () {
            var $select = $(this);
            var val = $select.parent().hasClass('bootstrap-select')
                ? $select.selectpicker('val')
                : $select.val();
            $select.prop('disabled', false).val(val || '');
        });
    }

    function bindSibaLeadFormSaveSync() {
        if (window.sibaLeadsFormSaveBound || typeof window.lead_profile_form_handler !== 'function') {
            return;
        }

        window.sibaLeadsFormSaveBound = true;
        var coreHandler = window.lead_profile_form_handler;

        window.lead_profile_form_handler = function (form) {
            syncLeadFormBeforeSave($('#lead-modal'));
            return coreHandler(form);
        };
    }

    function bindSibaKanbanRefreshOverride() {
        if (window.sibaLeadsKanbanOverrideBound || typeof window.leads_kanban !== 'function') {
            return;
        }

        window.sibaLeadsKanbanOverrideBound = true;
        var coreKanban = window.leads_kanban;

        window.leads_kanban = function () {
            if ($('.siba-leads-kan-ban').length && typeof window.siba_leads_kanban === 'function') {
                window.siba_leads_kanban();
                return;
            }

            return coreKanban.apply(this, arguments);
        };
    }

    $(function () {
        bindSibaKanbanRefreshOverride();
        bindSibaLeadOrderCompleteness();

        if (typeof window.lead_profile_form_handler === 'function') {
            bindSibaLeadFormSaveSync();
            return;
        }

        var attempts = 0;
        var waitForLeadHandler = window.setInterval(function () {
            attempts += 1;
            if (typeof window.lead_profile_form_handler === 'function') {
                window.clearInterval(waitForLeadHandler);
                bindSibaLeadFormSaveSync();
            } else if (attempts > 30) {
                window.clearInterval(waitForLeadHandler);
            }
        }, 100);
    });

    var financeCompletionLead = 0;
    function applyFinanceCompletionMode($modal){
        var $form=$modal.find('#lead_form'),action=$form.attr('action')||'',match=action.match(/\/leads\/lead\/(\d+)/),active=financeCompletionLead>0&&match&&Number(match[1])===financeCompletionLead;
        $modal.toggleClass('siba-leads-finance-completion',!!active);
        if(!active)return;
        getOrderRequiredFields().forEach(function(name){
            var fieldName=name;
            var $field=$form.find('[name="'+fieldName+'"]');
            if(!$field.length)return;
            if(name==='position_id'&&!$field.val()&&$form.find('[name="title"]').val())return;
            $field.prop('required',true);
            if($form.data('validator')){
                var rules={required:true};
                $field.rules('add',rules);
            }
        });
    }
    $(document).on('hidden.bs.modal.sibaFinanceCompletion','#lead-modal',function(){financeCompletionLead=0;});
    window.siba_leads_prompt_complete_lead = function (leadId, message) {
        leadId = parseInt(leadId, 10) || 0;
        if (message) {
            if (typeof alert_float === 'function') {
                alert_float('warning', message);
            } else {
                alert(message);
            }
        }
        if (leadId > 0 && typeof init_lead === 'function') {
            financeCompletionLead = leadId;
            init_lead(leadId, true);
        }
    };

    function bindSibaLeadOrderCompleteness() {
        if (window.sibaLeadsOrderCompletenessBound) {
            return;
        }
        window.sibaLeadsOrderCompletenessBound = true;

        $(document).on('click', '[data-siba-complete-lead]', function (e) {
            e.preventDefault();
            e.stopPropagation();
            var id = parseInt($(this).attr('data-siba-complete-lead'), 10) || 0;
            var msg = $(this).attr('data-siba-missing') || '';
            window.siba_leads_prompt_complete_lead(id, msg);
            return false;
        });

        try {
            var params = new URLSearchParams(window.location.search || '');
            var openLead = parseInt(params.get('open_lead') || '0', 10) || 0;
            var editMode = params.get('edit') === '1';
            if (openLead > 0 && typeof init_lead === 'function') {
                if (editMode) financeCompletionLead = openLead; // Existing financial-completion redirect contract.
                window.setTimeout(function () {
                    init_lead(openLead, editMode);
                }, 400);
                if (window.history && window.history.replaceState) {
                    params.delete('open_lead');
                    params.delete('edit');
                    var next = window.location.pathname + (params.toString() ? '?' + params.toString() : '');
                    window.history.replaceState({}, document.title, next);
                }
            }
        } catch (err) {
            // ignore
        }

        $(document).on('click', '#siba-leads-fail-submit', function () {
            window.siba_leads_submit_mark_failed();
        });
    }

    window.siba_leads_open_mark_failed = function (leadId) {
        leadId = parseInt(leadId, 10) || 0;
        if (!leadId) {
            return;
        }

        var reasons = window.sibaLeadsFailureReasons || [];
        var labels = window.sibaLeadsFailLabels || {};
        if (!reasons.length) {
            alert_float('warning', labels.noReasons || 'No failure reasons configured.');
            return;
        }

        var $modal = $('#siba-leads-mark-failed-modal');
        if (!$modal.length) {
            alert_float('danger', 'Fail modal missing');
            return;
        }

        $('#siba-leads-fail-lead-id').val(leadId);
        $('#siba-leads-fail-description').val('');
        var $select = $('#siba-leads-fail-reason');
        $select.val('');
        if ($select.hasClass('selectpicker') || $select.data('selectpicker')) {
            $select.selectpicker('val', '');
            $select.selectpicker('refresh');
        }
        $modal.modal('show');
    };

    window.siba_leads_submit_mark_failed = function () {
        var leadId = parseInt($('#siba-leads-fail-lead-id').val(), 10) || 0;
        var reasonId = parseInt($('#siba-leads-fail-reason').val(), 10) || 0;
        var description = $.trim($('#siba-leads-fail-description').val() || '');
        var labels = window.sibaLeadsFailLabels || {};

        if (!leadId) {
            return;
        }
        if (!reasonId) {
            alert_float('warning', labels.reasonRequired || 'Select a reason');
            return;
        }

        var $btn = $('#siba-leads-fail-submit');
        $btn.prop('disabled', true);

        $.post(admin_url + 'siba_leads/mark_failed', {
            lead_id: leadId,
            failure_reason_id: reasonId,
            failure_description: description
        }).done(function (raw) {
            var response = raw;
            if (typeof raw === 'string') {
                try { response = JSON.parse(raw); } catch (e) { response = {}; }
            }
            if (response && (response.success === true || response.success === 'true')) {
                alert_float('success', response.message || 'OK');
                $('#siba-leads-mark-failed-modal').modal('hide');
                $('body').find('#kan-ban li[data-lead-id="' + leadId + '"]').remove();
                $('body').find('tr#lead_' + leadId).remove();
                if (typeof siba_leads_kanban === 'function' && $('#kan-ban').length) {
                    siba_leads_kanban();
                }
                if (typeof init_lead_modal_data === 'function' && $('#lead-modal').is(':visible')) {
                    init_lead_modal_data(leadId);
                }
            } else {
                alert_float('danger', (response && response.message) ? response.message : 'Error');
            }
        }).fail(function (xhr) {
            alert_float('danger', xhr.responseText || 'Error');
        }).always(function () {
            $btn.prop('disabled', false);
        });
    };

    // Require a failure reason instead of core reasonless mark_as_lost.
    window.lead_mark_as_lost = function (id) {
        window.siba_leads_open_mark_failed(id);
    };

    // Restore failed/lost: clear Siba outcome + refresh board/list after core endpoint.
    window.lead_unmark_as_lost = function (id) {
        requestGetJSON('leads/unmark_as_lost/' + id)
            .done(function (response) {
                if (response.success === true || response.success == 'true') {
                    alert_float('success', response.message);
                    if (typeof _lead_init_data === 'function') {
                        _lead_init_data(response, response.id);
                    }
                    if (typeof siba_leads_kanban === 'function' && $('#kan-ban').length) {
                        siba_leads_kanban();
                    } else if (typeof leads_kanban === 'function' && $('#kan-ban').length) {
                        leads_kanban();
                    }
                    if (typeof table_leads !== 'undefined' && table_leads && table_leads.DataTable) {
                        try { table_leads.DataTable().ajax.reload(null, false); } catch (e) { /* ignore */ }
                    }
                    if ($('.table-siba-leads').length && $.fn.DataTable && $.fn.DataTable.isDataTable('.table-siba-leads')) {
                        try { $('.table-siba-leads').DataTable().ajax.reload(null, false); } catch (e2) { /* ignore */ }
                    }
                    // Failed archive page: drop the restored row.
                    $('table.table-siba-failed-leads tr').each(function () {
                        var href = $(this).find('a[onclick*="init_lead("]').attr('onclick') || '';
                        if (href.indexOf('init_lead(' + id + ')') !== -1) {
                            $(this).fadeOut(200, function () { $(this).remove(); });
                        }
                    });
                } else {
                    alert_float('danger', (response && response.message) ? response.message : 'Error');
                }
            })
            .fail(function (error) {
                alert_float('danger', error.responseText || 'Error');
            });
    };

    function siba_leads_relabel_mark_lost_menu() {
        var labels = window.sibaLeadsFailLabels || {};
        var title = labels.title || '';
        if (!title) {
            return;
        }
        $('#lead-more-dropdown a').each(function () {
            var onclick = String($(this).attr('onclick') || '');
            if (onclick.indexOf('lead_mark_as_lost') !== -1) {
                $(this).html('<i class="fa-solid fa-circle-xmark"></i> ' + title);
            }
        });
    }

    $(document).on('shown.bs.modal', '#lead-modal', function () {
        window.setTimeout(siba_leads_relabel_mark_lost_menu, 50);
    });

    function destroyFailedFilterPerfexPicker($input) {
        if (!$input || !$input.length) {
            return;
        }
        try {
            if ($input.data('DateTimePicker') && typeof $input.data('DateTimePicker').destroy === 'function') {
                $input.data('DateTimePicker').destroy();
            }
        } catch (e1) { /* ignore */ }
        try {
            if ($input.data('xdsoft_datetimepicker')) {
                $input.off().xdsoftDatetimepicker('destroy');
            }
        } catch (e2) { /* ignore */ }
        $input.removeClass('datepicker datetimepicker xdsoft_input');
        $input.parents('.form-group').find('.calendar-icon').off('click');
    }

    function initFailedJalaliDateInput($input, attempt) {
        if (!$input || !$input.length) {
            return;
        }
        if (typeof $.fn.persianDatepicker !== 'function') {
            attempt = attempt || 0;
            if (attempt < 25) {
                setTimeout(function () {
                    initFailedJalaliDateInput($input, attempt + 1);
                }, 120);
            }
            return;
        }

        destroyFailedFilterPerfexPicker($input);

        var instance = $input.data('sibaFailedPd') || $input.data('datepicker');
        if (instance && typeof instance.destroy === 'function') {
            try { instance.destroy(); } catch (e) { /* ignore */ }
        }
        $input.removeData('sibaFailedPd').removeData('datepicker');
        $input.off('.pwt').removeClass('pwt-datepicker-input-element');

        var raw = toLatinDigits($input.val()).trim();
        var hasValue = !!raw;
        var valueType = 'persian';
        var display = raw.replace(/-/g, '/');

        if (hasValue && isJalaliYmd(display)) {
            valueType = 'persian';
        } else if (hasValue) {
            valueType = 'gregorian';
        }

        if (hasValue && display) {
            $input.val(display).attr('value', display);
        }

        $input.attr('autocomplete', 'off');
        var forceLatinInput = function () {
            var v = toLatinDigits($input.val()).trim();
            if (v && v !== $input.val()) {
                $input.val(v).attr('value', v);
            }
            return v;
        };
        var pd = $input.persianDatepicker({
            format: 'YYYY/MM/DD',
            initialValue: hasValue,
            initialValueType: valueType,
            calendarType: 'persian',
            autoClose: true,
            observer: false,
            persianDigit: false,
            toolbox: { calendarSwitch: { enabled: false } },
            formatter: function (unix) {
                // Library default is persianDigit:true — force ASCII digits into the field.
                try {
                    if (typeof window.persianDate === 'function' && unix != null) {
                        return new window.persianDate(unix).toLocale('en').format('YYYY/MM/DD');
                    }
                } catch (eFmt) { /* fall through */ }
                var cur = forceLatinInput();
                return cur || toLatinDigits($input.val()).trim();
            },
            onSelect: function () {
                forceLatinInput();
            },
            onSet: function () {
                forceLatinInput();
            }
        });
        $input.data('sibaFailedPd', pd);

        // Normalize immediately and after the picker finishes painting.
        forceLatinInput();
        setTimeout(forceLatinInput, 0);
        setTimeout(forceLatinInput, 80);
        $input.off('change.sibaJalaliLatin input.sibaJalaliLatin blur.sibaJalaliLatin')
            .on('change.sibaJalaliLatin input.sibaJalaliLatin blur.sibaJalaliLatin', forceLatinInput);

        $input.closest('.input-group').find('.calendar-icon').off('click.sibaFailedJalali')
            .on('click.sibaFailedJalali', function (e) {
                e.preventDefault();
                e.stopPropagation();
                $input.trigger('click').focus();
            });
    }

    window.siba_leads_init_failed_jalali_filters = function () {
        var $form = $('#siba-leads-failed-filters, #siba-leads-successful-filters, #siba-leads-reports-filters, #siba-leads-filtered-filters');
        if (!$form.length) {
            return;
        }
        $form.find('#date_from, #date_to, .siba-jalali-datepicker').each(function () {
            initFailedJalaliDateInput($(this));
        });

        // Before GET submit, rewrite Persian digits so query string stays ASCII.
        $form.off('submit.sibaJalaliLatin').on('submit.sibaJalaliLatin', function () {
            $form.find('#date_from, #date_to, .siba-jalali-datepicker').each(function () {
                var $el = $(this);
                var v = toLatinDigits($el.val()).trim();
                $el.val(v);
            });
        });

        // Clean Persian digits already present in the address bar (bookmarked / old links).
        try {
            if (window.history && window.history.replaceState && window.location.search) {
                var params = new URLSearchParams(window.location.search);
                var dirty = false;
                ['date_from', 'date_to'].forEach(function (key) {
                    if (!params.has(key)) {
                        return;
                    }
                    var cur = params.get(key) || '';
                    var lat = toLatinDigits(cur);
                    if (lat !== cur) {
                        params.set(key, lat);
                        dirty = true;
                    }
                });
                if (dirty) {
                    var qs = params.toString();
                    window.history.replaceState(null, '', window.location.pathname + (qs ? '?' + qs : ''));
                }
            }
        } catch (eHist) { /* ignore */ }
    };

    window.siba_leads_init_reports_jalali_filters = window.siba_leads_init_failed_jalali_filters;

    /**
     * Unified lead modal timeline (notes + activity + tasks + task reports).
     */
    window.siba_leads_load_lead_timeline = function (leadId, force) {
        leadId = parseInt(leadId, 10) || 0;
        if (leadId < 1) {
            return;
        }

        var $pane = $('#siba_lead_timeline');
        if (!$pane.length) {
            return;
        }

        var $wrap = $pane.find('.siba-lead-timeline');
        var $loading = $wrap.find('.siba-lead-timeline__loading');
        var $body = $wrap.find('.siba-lead-timeline__body');

        if (!force && $wrap.data('loaded-lead-id') === leadId && $body.html()) {
            return;
        }

        $loading.removeClass('hide');
        $body.addClass('hide').empty();
        $wrap.data('loaded-lead-id', leadId);

        $.get(admin_url + 'siba_leads/timeline/' + leadId)
            .done(function (html) {
                $body.html(html).removeClass('hide');
                $loading.addClass('hide');
                if (typeof init_datepicker === 'function') {
                    // no-op; keep for future date widgets in timeline
                }
                try {
                    $body.find('[data-toggle="tooltip"]').tooltip({ container: 'body' });
                } catch (eTip) { /* ignore */ }
            })
            .fail(function () {
                $loading.addClass('hide');
                var msg = (window.sibaLeadsTimelineLabels && window.sibaLeadsTimelineLabels.loadError)
                    ? window.sibaLeadsTimelineLabels.loadError
                    : 'Failed to load timeline.';
                $body.html('<div class="alert alert-danger">' + msg + '</div>').removeClass('hide');
            });
    };

    $(document).on('shown.bs.tab', 'a[href="#siba_lead_timeline"]', function () {
        var leadId = parseInt($(this).attr('data-lead-id'), 10)
            || parseInt($('#siba_lead_timeline .siba-lead-timeline').attr('data-lead-id'), 10)
            || 0;
        if (leadId > 0) {
            window.siba_leads_load_lead_timeline(leadId, false);
        }
    });

    $(document).on('click', '#siba_lead_timeline .siba-lead-timeline__filter', function (e) {
        e.preventDefault();
        var $btn = $(this);
        var filter = $btn.attr('data-filter') || 'all';
        var $root = $btn.closest('.siba-lead-timeline__body');

        $btn.addClass('is-active').siblings('.siba-lead-timeline__filter').removeClass('is-active');

        $root.find('.siba-lead-timeline__item').each(function () {
            var type = $(this).attr('data-type') || '';
            if (filter === 'all' || type === filter) {
                $(this).removeClass('is-filtered-out');
            } else {
                $(this).addClass('is-filtered-out');
            }
        });
    });

    // Reset cache when lead modal is closed so next open reloads fresh data.
    $(document).on('hidden.bs.modal', '#lead-modal', function () {
        var $wrap = $('#siba_lead_timeline .siba-lead-timeline');
        $wrap.removeData('loaded-lead-id');
        $wrap.find('.siba-lead-timeline__body').empty().addClass('hide');
        $wrap.find('.siba-lead-timeline__loading').removeClass('hide');
    });
})();
