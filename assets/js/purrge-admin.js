/**
 * Purrge Admin JavaScript
 * Async scanning, single-item purging, table inspection, and granular revisions manager
 */

(function($) {
    'use strict';

    var PurrgeApp = {
        tablesCache: [],
        revisionsPostsCache: [],
        activeTableFilter: 'all',

        icons: {
            spark: '<svg class="purrge-icon-sm" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M11.3 1.046A1 1 0 0112 2v5h4a1 1 0 01.82 1.573l-7 10A1 1 0 018 18v-5H4a1 1 0 01-.82-1.573l7-10a1 1 0 011.12-.38z" clip-rule="evenodd"/></svg>',
            trash: '<svg class="purrge-icon-sm" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M9 2a1 1 0 00-.894.553L7.382 4H4a1 1 0 000 2v10a2 2 0 002 2h8a2 2 0 002-2V6a1 1 0 100-2h-3.382l-.724-1.447A1 1 0 0011 2H9zM7 8a1 1 0 012 0v6a1 1 0 11-2 0V8zm5-1a1 1 0 00-1 1v6a1 1 0 102 0V8a1 1 0 00-1-1z" clip-rule="evenodd"/></svg>',
            lock: '<svg class="purrge-icon-sm" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M5 9V7a5 5 0 0110 0v2a2 2 0 012 2v5a2 2 0 01-2 2H5a2 2 0 01-2-2v-5a2 2 0 012-2zm8-2v2H7V7a3 3 0 016 0z" clip-rule="evenodd"/></svg>',
            close: '<svg class="purrge-icon-sm" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M4.293 4.293a1 1 0 011.414 0L10 8.586l4.293-4.293a1 1 0 111.414 1.414L11.414 10l4.293 4.293a1 1 0 01-1.414 1.414L10 11.414l-4.293 4.293a1 1 0 01-1.414-1.414L8.586 10 4.293 5.707a1 1 0 010-1.414z" clip-rule="evenodd"/></svg>',
            search: '<svg class="purrge-icon-sm" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M8 4a4 4 0 100 8 4 4 0 000-8zM2 8a6 6 0 1110.89 3.476l4.817 4.817a1 1 0 01-1.414 1.414l-4.816-4.816A6 6 0 012 8z" clip-rule="evenodd"/></svg>',
            clean: '<svg class="purrge-icon-sm" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M5 2a1 1 0 011 1v1h1a1 1 0 010 2H6v1a1 1 0 01-2 0V6H3a1 1 0 010-2h1V3a1 1 0 011-1zm0 10a1 1 0 011 1v1h1a1 1 0 110 2H6v1a1 1 0 11-2 0v-1H3a1 1 0 110-2h1v-1a1 1 0 011-1zM12 2a1 1 0 01.967.744L14.146 7.2 17.5 9.134a1 1 0 010 1.732l-3.354 1.935-1.18 4.455a1 1 0 01-1.933 0L9.854 12.8 6.5 10.866a1 1 0 010-1.732l3.354-1.935 1.18-4.455A1 1 0 0112 2z" clip-rule="evenodd"/></svg>',
            toastCheck: '<svg class="purrge-icon-sm" viewBox="0 0 20 20" fill="#10b981"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/></svg>',
            toastAlert: '<svg class="purrge-icon-sm" viewBox="0 0 20 20" fill="#ef4444"><path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7 4a1 1 0 11-2 0 1 1 0 012 0zm-1-9a1 1 0 00-1 1v4a1 1 0 102 0V6a1 1 0 00-1-1z" clip-rule="evenodd"/></svg>'
        },

        init: function() {
            this.bindEvents();
            this.runScan();
            this.loadTables();
            this.loadRevisionsTree();
        },

        bindEvents: function() {
            var self = this;

            // Tab switching
            $('.purrge-tab-btn').on('click', function(e) {
                e.preventDefault();
                var tab = $(this).data('tab');
                $('.purrge-tab-btn').removeClass('purrge-tab-active');
                $(this).addClass('purrge-tab-active');

                $('.purrge-tab-pane').removeClass('purrge-tab-pane-active');
                $('#purrge-pane-' + tab).addClass('purrge-tab-pane-active');

                if (tab === 'revisions') {
                    self.loadRevisionsTree();
                } else if (tab === 'tables') {
                    self.loadTables();
                }
            });

            // Rescan button
            $('#purrge-scan-btn').on('click', function(e) {
                e.preventDefault();
                self.runScan();
                self.loadTables();
                self.loadRevisionsTree();
            });

            // Deep clean all button
            $('#purrge-deep-clean-btn').on('click', function(e) {
                e.preventDefault();
                self.deepCleanAll();
            });

            // Single clutter item clean (delegated)
            $('#purrge-categories-container').on('click', '.purrge-item-btn', function(e) {
                e.preventDefault();
                var $btn = $(this);
                var target = $btn.data('target');
                var isSafe = $btn.data('safe');

                if (!isSafe) {
                    if (!confirm(purrgeData.i18n.singleCleanConfirm)) {
                        return;
                    }
                }

                self.cleanSingleItem(target, $btn);
            });

            // Jump to Granular Revisions Manager Tab from Dashboard
            $('#purrge-categories-container').on('click', '#purrge-open-revisions-modal', function(e) {
                e.preventDefault();
                $('.purrge-tab-btn[data-tab="revisions"]').trigger('click');
            });

            // Refresh Revisions Tab button
            $('#purrge-refresh-revisions-btn').on('click', function(e) {
                e.preventDefault();
                self.loadRevisionsTree();
            });

            // Revisions search filter
            $('#purrge-rev-search').on('input', function() {
                self.renderRevisionsList();
            });

            // Quick Select Buttons
            $('#purrge-sel-all').on('click', function(e) {
                e.preventDefault();
                $('.purrge-rev-checkbox').prop('checked', true);
                $('.purrge-parent-rev-checkbox').prop('checked', true).prop('indeterminate', false);
                self.updateSelectedRevsCount();
            });

            $('#purrge-desel-all').on('click', function(e) {
                e.preventDefault();
                $('.purrge-rev-checkbox').prop('checked', false);
                $('.purrge-parent-rev-checkbox').prop('checked', false).prop('indeterminate', false);
                self.updateSelectedRevsCount();
            });

            $('#purrge-sel-older-1').on('click', function(e) {
                e.preventDefault();
                self.quickSelectOlderThan(1);
            });

            $('#purrge-sel-older-3').on('click', function(e) {
                e.preventDefault();
                self.quickSelectOlderThan(3);
            });

            // Parent Post Checkbox toggle
            $('#purrge-revisions-list-container').on('change', '.purrge-parent-rev-checkbox', function() {
                var $card = $(this).closest('.purrge-rev-post-card');
                var isChecked = $(this).is(':checked');
                $card.find('.purrge-rev-checkbox').prop('checked', isChecked);
                self.updateSelectedRevsCount();
            });

            // Child Revision Checkbox toggle
            $('#purrge-revisions-list-container').on('change', '.purrge-rev-checkbox', function() {
                var $card = $(this).closest('.purrge-rev-post-card');
                var total = $card.find('.purrge-rev-checkbox').length;
                var checked = $card.find('.purrge-rev-checkbox:checked').length;
                var $parentCb = $card.find('.purrge-parent-rev-checkbox');

                if (checked === 0) {
                    $parentCb.prop('checked', false).prop('indeterminate', false);
                } else if (checked === total) {
                    $parentCb.prop('checked', true).prop('indeterminate', false);
                } else {
                    $parentCb.prop('checked', false).prop('indeterminate', true);
                }

                self.updateSelectedRevsCount();
            });

            // Expand/Collapse post revisions list
            $('#purrge-revisions-list-container').on('click', '.purrge-rev-toggle-btn', function(e) {
                e.preventDefault();
                var $card = $(this).closest('.purrge-rev-post-card');
                var $list = $card.find('.purrge-rev-items-list');
                $list.slideToggle(150);
                var isVisible = $list.is(':visible');
                $(this).text(isVisible ? 'Hide' : 'View (' + $card.find('.purrge-rev-subitem').length + ')');
            });

            // Delete Selected Revisions Button
            $('#purrge-delete-selected-revs-btn').on('click', function(e) {
                e.preventDefault();
                self.deleteSelectedRevisions();
            });

            // Refresh tables button
            $('#purrge-refresh-tables-btn').on('click', function(e) {
                e.preventDefault();
                self.loadTables();
            });

            // Filter pills for tables
            $('.purrge-table-filter-pills').on('click', '.purrge-pill', function(e) {
                e.preventDefault();
                $('.purrge-pill').removeClass('purrge-pill-active');
                $(this).addClass('purrge-pill-active');
                self.activeTableFilter = $(this).data('filter');
                self.renderTablesRows();
            });

            // Search filter for tables
            $('#purrge-table-search').on('input', function() {
                self.renderTablesRows();
            });

            // Table row: Optimize Single Table
            $('#purrge-tables-tbody').on('click', '.purrge-btn-opt', function(e) {
                e.preventDefault();
                var table = $(this).data('table');
                self.optimizeSingleTable(table, $(this));
            });

            // Table row: Empty (Truncate) Single Table
            $('#purrge-tables-tbody').on('click', '.purrge-btn-empty', function(e) {
                e.preventDefault();
                var table = $(this).data('table');
                var msg = purrgeData.i18n.truncateConfirm.replace('{table}', table);
                if (confirm(msg)) {
                    self.truncateSingleTable(table, $(this));
                }
            });

            // Table row: Drop Single Table
            $('#purrge-tables-tbody').on('click', '.purrge-btn-drop', function(e) {
                e.preventDefault();
                var table = $(this).data('table');
                var msg = purrgeData.i18n.dropConfirm.replace('{table}', table);
                if (confirm(msg)) {
                    self.dropSingleTable(table, $(this));
                }
            });

            // Settings form submit
            $('#purrge-settings-form').on('submit', function(e) {
                e.preventDefault();
                self.saveSettings($(this));
            });
        },

        showToast: function(message, isError) {
            var $toast = $('#purrge-toast');
            $toast.find('.purrge-toast-msg').text(message);
            $toast.find('.purrge-toast-icon').html(isError ? PurrgeApp.icons.toastAlert : PurrgeApp.icons.toastCheck);
            $toast.addClass('purrge-toast-visible');

            clearTimeout(this.toastTimeout);
            this.toastTimeout = setTimeout(function() {
                $toast.removeClass('purrge-toast-visible');
            }, 3500);
        },

        runScan: function() {
            var self = this;
            var $scanBtn = $('#purrge-scan-btn');
            $scanBtn.prop('disabled', true).css('opacity', 0.7);

            var $status = $('#purrge-overall-status');
            $status.attr('class', 'purrge-status-pill purrge-status-idle')
                   .find('.purrge-status-text').text(purrgeData.i18n.scanning);

            $.ajax({
                url: purrgeData.ajaxUrl,
                type: 'POST',
                dataType: 'json',
                data: {
                    action: 'purrge_scan',
                    nonce: purrgeData.nonce
                },
                success: function(response) {
                    $scanBtn.prop('disabled', false).css('opacity', 1);
                    if (response.success && response.data) {
                        self.renderDashboard(response.data);
                    } else {
                        self.showToast(purrgeData.i18n.errorOccurred, true);
                    }
                },
                error: function() {
                    $scanBtn.prop('disabled', false).css('opacity', 1);
                    self.showToast(purrgeData.i18n.errorOccurred, true);
                }
            });
        },

        renderDashboard: function(data) {
            var self = this;
            var stats = data.db_stats;
            var clutterCount = data.total_clutter_items;
            var overhead = stats.total_overhead;

            // 1. Update Top Metrics
            $('#purrge-stat-db-size').text(stats.total_size_fmt || '-');
            $('#purrge-stat-tables-count').text(stats.wp_table_count + ' WordPress tables');
            $('#purrge-stat-clutter-count').text(clutterCount);
            $('#purrge-stat-overhead').text(stats.total_overhead_fmt || '-');
            $('#purrge-stat-frag-count').text(stats.fragmented_tables.length + ' fragmented tables');

            // 2. Update Status Pill
            var $status = $('#purrge-overall-status');
            if (clutterCount === 0 && overhead === 0) {
                $status.attr('class', 'purrge-status-pill purrge-status-clean')
                       .find('.purrge-status-text').text(purrgeData.i18n.allCleanTitle);
                $('#purrge-deep-clean-btn').prop('disabled', true).css('opacity', 0.6);
            } else {
                $status.attr('class', 'purrge-status-pill purrge-status-warning')
                       .find('.purrge-status-text').text(clutterCount + ' Clutter items found');
                $('#purrge-deep-clean-btn').prop('disabled', false).css('opacity', 1);
            }

            // 3. Render Categories
            var $container = $('#purrge-categories-container');
            $container.empty();

            $.each(data.categories, function(catKey, cat) {
                var $card = $('<div class="purrge-cat-card"></div>');
                var $header = $('<div class="purrge-cat-header">' +
                    '<div class="purrge-cat-title-wrap">' +
                        '<h3>' + cat.title + '</h3>' +
                        '<p>' + cat.description + '</p>' +
                    '</div>' +
                '</div>');
                $card.append($header);

                var $itemsWrap = $('<div class="purrge-cat-items"></div>');

                $.each(cat.items, function(itemKey, item) {
                    var isClean = (item.count === 0);
                    var badgeClass = isClean ? 'purrge-badge-clean' : 'purrge-badge-bloat';
                    var badgeText = isClean ? 'Clean' : (item.count + ' to purrge');
                    var disabledAttr = isClean ? 'disabled' : '';

                    var actionsHtml = '<span class="purrge-count-badge ' + badgeClass + '">' + badgeText + '</span>';

                    // Add "Inspect & Select" button for post revisions
                    if (itemKey === 'post_revisions') {
                        actionsHtml += '<button type="button" class="purrge-btn-inspect-revs" id="purrge-open-revisions-modal" title="Select specific revisions to delete">' + PurrgeApp.icons.search + ' Select & Manage</button>';
                    }

                    actionsHtml += '<button type="button" class="purrge-item-btn" data-target="' + itemKey + '" data-safe="' + (item.safe ? '1' : '0') + '" ' + disabledAttr + '>' +
                        PurrgeApp.icons.clean + ' Purrge' +
                    '</button>';

                    var $row = $(
                        '<div class="purrge-item-row" id="purrge-row-' + itemKey + '">' +
                            '<div class="purrge-item-info">' +
                                '<div class="purrge-item-name">' +
                                    item.name +
                                    (!item.safe ? ' <span style="font-size:0.75rem; color:#dc2626; font-weight:normal;">(Permanent)</span>' : '') +
                                '</div>' +
                                '<div class="purrge-item-desc">' + item.description + '</div>' +
                            '</div>' +
                            '<div class="purrge-item-actions">' + actionsHtml + '</div>' +
                        '</div>'
                    );

                    $itemsWrap.append($row);
                });

                $card.append($itemsWrap);
                $container.append($card);
            });
        },

        cleanSingleItem: function(target, $btn) {
            var self = this;
            var originalText = $btn.html();
            $btn.prop('disabled', true).html('<span class="purrge-spinner" style="width:14px;height:14px;border-width:2px;margin:0;display:inline-block;vertical-align:middle;"></span>');

            $.ajax({
                url: purrgeData.ajaxUrl,
                type: 'POST',
                dataType: 'json',
                data: {
                    action: 'purrge_clean_item',
                    target: target,
                    nonce: purrgeData.nonce
                },
                success: function(response) {
                    $btn.html(originalText);
                    if (response.success && response.data) {
                        self.showToast(response.data.result.message);
                        self.renderDashboard(response.data.fresh_scan);
                        self.loadTables();

                        var totalRevs = 0;
                        $.each(self.revisionsPostsCache, function(_, p) {
                            totalRevs += (p.revision_count || 0);
                        });
                        $('#purrge-tab-revisions-badge').text(totalRevs);
                    } else {
                        $btn.prop('disabled', false);
                        self.showToast(response.data ? response.data.message : purrgeData.i18n.errorOccurred, true);
                    }
                },
                error: function() {
                    $btn.prop('disabled', false).html(originalText);
                    self.showToast(purrgeData.i18n.errorOccurred, true);
                }
            });
        },

        deepCleanAll: function() {
            var self = this;
            if (!confirm(purrgeData.i18n.deepCleanConfirm)) {
                return;
            }

            var $btn = $('#purrge-deep-clean-btn');
            var originalText = $btn.html();
            $btn.prop('disabled', true).html('<span class="purrge-spinner" style="width:14px;height:14px;border-width:2px;margin:0;display:inline-block;vertical-align:middle;"></span> ' + purrgeData.i18n.cleaning);

            $.ajax({
                url: purrgeData.ajaxUrl,
                type: 'POST',
                dataType: 'json',
                data: {
                    action: 'purrge_clean_all',
                    nonce: purrgeData.nonce
                },
                success: function(response) {
                    $btn.html(originalText);
                    if (response.success && response.data) {
                        var cleanedTotal = response.data.total_cleaned;
                        self.showToast('Successfully purrged ' + cleanedTotal + ' items!');
                        self.renderDashboard(response.data.fresh_scan);
                        self.loadTables();

                        var totalRevs = 0;
                        $.each(self.revisionsPostsCache, function(_, p) {
                            totalRevs += (p.revision_count || 0);
                        });
                        $('#purrge-tab-revisions-badge').text(totalRevs);
                    } else {
                        $btn.prop('disabled', false);
                        self.showToast(purrgeData.i18n.errorOccurred, true);
                    }
                },
                error: function() {
                    $btn.prop('disabled', false).html(originalText);
                    self.showToast(purrgeData.i18n.errorOccurred, true);
                }
            });
        },

        loadRevisionsTree: function() {
            var self = this;
            var $container = $('#purrge-revisions-list-container');
            $container.html('<div class="purrge-loading-placeholder" style="padding: 40px;"><div class="purrge-spinner"></div><p>' + purrgeData.i18n.loadingRevisions + '</p></div>');

            $.ajax({
                url: purrgeData.ajaxUrl,
                type: 'POST',
                dataType: 'json',
                data: {
                    action: 'purrge_get_revisions_tree',
                    nonce: purrgeData.nonce
                },
                success: function(response) {
                    if (response.success && response.data) {
                        self.revisionsPostsCache = response.data.posts || [];
                        self.renderRevisionsList();

                        var totalRevs = 0;
                        $.each(self.revisionsPostsCache, function(_, p) {
                            totalRevs += (p.revision_count || 0);
                        });
                        $('#purrge-tab-revisions-badge').text(totalRevs);
                    } else {
                        $container.html('<p style="text-align:center; padding:30px; color:#ef4444;">' + purrgeData.i18n.errorOccurred + '</p>');
                    }
                },
                error: function() {
                    $container.html('<p style="text-align:center; padding:30px; color:#ef4444;">' + purrgeData.i18n.errorOccurred + '</p>');
                }
            });
        },

        renderRevisionsList: function() {
            var self = this;
            var query = ($('#purrge-rev-search').val() || '').toLowerCase().trim();
            var $container = $('#purrge-revisions-list-container');
            $container.empty();

            var filtered = $.grep(this.revisionsPostsCache, function(p) {
                if (query.length > 0) {
                    return p.parent_title.toLowerCase().indexOf(query) !== -1 || p.post_type.toLowerCase().indexOf(query) !== -1;
                }
                return true;
            });

            if (filtered.length === 0) {
                $container.html('<div style="text-align:center; padding:40px; color:#64748b;"><p style="font-size:1.1rem; margin-bottom:4px; font-weight:600;">No post revisions found</p><p style="font-size:0.85rem;">All your post revisions are already trimmed and clean.</p></div>');
                self.updateSelectedRevsCount();
                return;
            }

            $.each(filtered, function(_, post) {
                var $card = $('<div class="purrge-rev-post-card" data-parent-id="' + post.parent_id + '"></div>');

                var editLink = post.edit_url ? ' <a href="' + post.edit_url + '" target="_blank" class="purrge-rev-post-title">' + post.parent_title + '</a>' : '<span class="purrge-rev-post-title">' + post.parent_title + '</span>';

                var $header = $(
                    '<div class="purrge-rev-post-header">' +
                        '<div class="purrge-rev-post-left">' +
                            '<input type="checkbox" class="purrge-parent-rev-checkbox" title="Select all revisions for this post">' +
                            editLink +
                            '<span class="purrge-tag purrge-tag-core">' + post.post_type + '</span>' +
                        '</div>' +
                        '<div class="purrge-rev-post-actions">' +
                            '<span class="purrge-count-badge purrge-badge-bloat">' + post.revision_count + ' revisions</span>' +
                            '<button type="button" class="purrge-rev-toggle-btn">View (' + post.revision_count + ')</button>' +
                        '</div>' +
                    '</div>'
                );
                $card.append($header);

                var $list = $('<div class="purrge-rev-items-list" style="display:none;"></div>');
                $.each(post.revisions, function(idx, rev) {
                    var latestBadge = rev.is_latest ? ' <span class="purrge-rev-latest-tag">Latest</span>' : '';
                    var $subitem = $(
                        '<div class="purrge-rev-subitem">' +
                            '<div class="purrge-rev-subitem-left">' +
                                '<input type="checkbox" class="purrge-rev-checkbox" value="' + rev.id + '" data-is-latest="' + (rev.is_latest ? '1' : '0') + '" data-parent-id="' + post.parent_id + '">' +
                                '<span class="purrge-rev-date">' + rev.date_fmt + '</span>' +
                                '<span class="purrge-rev-ago">(' + rev.time_ago + ' ago)</span>' +
                                latestBadge +
                            '</div>' +
                            '<div class="purrge-rev-author">by ' + rev.author + '</div>' +
                        '</div>'
                    );
                    $list.append($subitem);
                });

                $card.append($list);
                $container.append($card);
            });

            this.updateSelectedRevsCount();
        },

        quickSelectOlderThan: function(keepCount) {
            $('.purrge-rev-post-card').each(function() {
                var $checkboxes = $(this).find('.purrge-rev-checkbox');
                $checkboxes.each(function(idx) {
                    // Revisions are sorted descending (idx 0 is newest)
                    if (idx < keepCount) {
                        $(this).prop('checked', false);
                    } else {
                        $(this).prop('checked', true);
                    }
                });

                var total = $checkboxes.length;
                var checked = $(this).find('.purrge-rev-checkbox:checked').length;
                var $parentCb = $(this).find('.purrge-parent-rev-checkbox');

                if (checked === 0) {
                    $parentCb.prop('checked', false).prop('indeterminate', false);
                } else if (checked === total) {
                    $parentCb.prop('checked', true).prop('indeterminate', false);
                } else {
                    $parentCb.prop('checked', false).prop('indeterminate', true);
                }
            });

            this.updateSelectedRevsCount();
        },

        updateSelectedRevsCount: function() {
            var selectedCount = $('.purrge-rev-checkbox:checked').length;
            $('#purrge-selected-revs-count').text(selectedCount);
            var $btn = $('#purrge-delete-selected-revs-btn');

            if (selectedCount > 0) {
                $btn.prop('disabled', false).html(PurrgeApp.icons.trash + ' Delete ' + selectedCount + ' Selected Revisions');
            } else {
                $btn.prop('disabled', true).html(PurrgeApp.icons.trash + ' Delete Selected Revisions');
            }
        },

        deleteSelectedRevisions: function() {
            var self = this;
            var ids = [];
            $('.purrge-rev-checkbox:checked').each(function() {
                ids.push($(this).val());
            });

            if (ids.length === 0) {
                self.showToast(purrgeData.i18n.selectRevisions, true);
                return;
            }

            var confirmMsg = purrgeData.i18n.deleteRevsConfirm.replace('{count}', ids.length);
            if (!confirm(confirmMsg)) {
                return;
            }

            var $btn = $('#purrge-delete-selected-revs-btn');
            var originalText = $btn.html();
            $btn.prop('disabled', true).html('<span class="purrge-spinner" style="width:14px;height:14px;border-width:2px;margin:0;display:inline-block;vertical-align:middle;"></span> Deleting...');

            $.ajax({
                url: purrgeData.ajaxUrl,
                type: 'POST',
                dataType: 'json',
                data: {
                    action: 'purrge_delete_specific_revisions',
                    revision_ids: ids,
                    nonce: purrgeData.nonce
                },
                success: function(response) {
                    $btn.prop('disabled', false).html(originalText);
                    if (response.success && response.data) {
                        self.showToast(response.data.message);
                        self.revisionsPostsCache = response.data.fresh_posts || [];
                        self.renderRevisionsList();
                        self.renderDashboard(response.data.fresh_scan);
                        self.loadTables();

                        var totalRevs = 0;
                        $.each(self.revisionsPostsCache, function(_, p) {
                            totalRevs += (p.revision_count || 0);
                        });
                        $('#purrge-tab-revisions-badge').text(totalRevs);
                    } else {
                        self.showToast(response.data ? response.data.message : purrgeData.i18n.errorOccurred, true);
                    }
                },
                error: function() {
                    $btn.prop('disabled', false).html(originalText);
                    self.showToast(purrgeData.i18n.errorOccurred, true);
                }
            });
        },

        loadTables: function() {
            var self = this;
            $.ajax({
                url: purrgeData.ajaxUrl,
                type: 'POST',
                dataType: 'json',
                data: {
                    action: 'purrge_get_tables',
                    nonce: purrgeData.nonce
                },
                success: function(response) {
                    if (response.success && response.data) {
                        self.tablesCache = response.data.tables || [];
                        self.updateTableFilterCounts(self.tablesCache);
                        self.renderTablesRows();
                        $('#purrge-tab-tables-badge').text(self.tablesCache.length);
                    }
                }
            });
        },

        updateTableFilterCounts: function(tables) {
            var counts = { all: tables.length, core: 0, plugin: 0, orphan: 0, overhead: 0 };
            $.each(tables, function(_, t) {
                if (t.is_core) {
                    counts.core++;
                } else if (t.source.type === 'plugin') {
                    counts.plugin++;
                } else {
                    counts.orphan++;
                }

                if (t.overhead > 0) {
                    counts.overhead++;
                }
            });

            $('#purrge-count-all').text(counts.all);
            $('#purrge-count-core').text(counts.core);
            $('#purrge-count-plugin').text(counts.plugin);
            $('#purrge-count-orphan').text(counts.orphan);
            $('#purrge-count-overhead').text(counts.overhead);
        },

        renderTablesRows: function() {
            var self = this;
            var filter = this.activeTableFilter;
            var query = ($('#purrge-table-search').val() || '').toLowerCase().trim();
            var $tbody = $('#purrge-tables-tbody');
            $tbody.empty();

            var filtered = $.grep(this.tablesCache, function(t) {
                // Filter pill check
                if (filter === 'core' && !t.is_core) return false;
                if (filter === 'plugin' && (t.is_core || t.source.type !== 'plugin')) return false;
                if (filter === 'orphan' && (t.is_core || t.source.type === 'plugin')) return false;
                if (filter === 'overhead' && t.overhead <= 0) return false;

                // Search query check
                if (query.length > 0) {
                    var matchName = t.name.toLowerCase().indexOf(query) !== -1;
                    var matchSource = t.source.name.toLowerCase().indexOf(query) !== -1;
                    if (!matchName && !matchSource) return false;
                }

                return true;
            });

            if (filtered.length === 0) {
                $tbody.append('<tr><td colspan="7" style="text-align:center; padding: 30px; color:#64748b;">No matching database tables found.</td></tr>');
                return;
            }

            $.each(filtered, function(_, t) {
                var tagClass = 'purrge-tag-plugin';
                if (t.is_core) {
                    tagClass = 'purrge-tag-core';
                } else if (t.source.type === 'orphan') {
                    tagClass = 'purrge-tag-orphan';
                }

                var overheadHtml = '<span style="color:#94a3b8;">-</span>';
                if (t.overhead > 0) {
                    overheadHtml = '<span style="color:#d97706; font-weight:700;">' + t.overhead_fmt + '</span>';
                }

                var actionsHtml = '<div class="purrge-action-btns">';
                actionsHtml += '<button type="button" class="purrge-action-btn purrge-btn-opt" data-table="' + t.name + '" title="Optimize table">' + PurrgeApp.icons.spark + ' Optimize</button>';

                if (t.is_core) {
                    actionsHtml += '<span class="purrge-badge-locked" title="Core WordPress tables are protected">' + PurrgeApp.icons.lock + ' Protected Core</span>';
                } else {
                    actionsHtml += '<button type="button" class="purrge-action-btn purrge-btn-empty" data-table="' + t.name + '" title="Empty all rows (Truncate)">' + PurrgeApp.icons.trash + ' Empty</button>';
                    actionsHtml += '<button type="button" class="purrge-action-btn purrge-btn-drop" data-table="' + t.name + '" title="Permanently drop table">' + PurrgeApp.icons.close + ' Drop</button>';
                }
                actionsHtml += '</div>';

                var rowHtml = '<tr>' +
                    '<td><span class="purrge-table-name">' + t.name + '</span></td>' +
                    '<td><span class="purrge-tag ' + tagClass + '">' + t.source.name + '</span></td>' +
                    '<td>' + t.rows_fmt + '</td>' +
                    '<td>' + t.data_size_fmt + '</td>' +
                    '<td>' + t.index_size_fmt + '</td>' +
                    '<td>' + overheadHtml + '</td>' +
                    '<td style="text-align: right;">' + actionsHtml + '</td>' +
                '</tr>';

                $tbody.append(rowHtml);
            });
        },

        optimizeSingleTable: function(table, $btn) {
            var self = this;
            var originalText = $btn.text();
            $btn.prop('disabled', true).text('...');

            $.ajax({
                url: purrgeData.ajaxUrl,
                type: 'POST',
                dataType: 'json',
                data: {
                    action: 'purrge_optimize_single_table',
                    table: table,
                    nonce: purrgeData.nonce
                },
                success: function(response) {
                    $btn.prop('disabled', false).text(originalText);
                    if (response.success && response.data) {
                        self.showToast(response.data.message);
                        self.tablesCache = response.data.tables_data.tables || [];
                        self.updateTableFilterCounts(self.tablesCache);
                        self.renderTablesRows();
                        self.runScan();
                    } else {
                        self.showToast(response.data ? response.data.message : purrgeData.i18n.errorOccurred, true);
                    }
                },
                error: function() {
                    $btn.prop('disabled', false).text(originalText);
                    self.showToast(purrgeData.i18n.errorOccurred, true);
                }
            });
        },

        truncateSingleTable: function(table, $btn) {
            var self = this;
            var originalText = $btn.text();
            $btn.prop('disabled', true).text('...');

            $.ajax({
                url: purrgeData.ajaxUrl,
                type: 'POST',
                dataType: 'json',
                data: {
                    action: 'purrge_truncate_table',
                    table: table,
                    nonce: purrgeData.nonce
                },
                success: function(response) {
                    $btn.prop('disabled', false).text(originalText);
                    if (response.success && response.data) {
                        self.showToast(response.data.message);
                        self.tablesCache = response.data.tables_data.tables || [];
                        self.updateTableFilterCounts(self.tablesCache);
                        self.renderTablesRows();
                        self.runScan();
                    } else {
                        self.showToast(response.data ? response.data.message : purrgeData.i18n.errorOccurred, true);
                    }
                },
                error: function() {
                    $btn.prop('disabled', false).text(originalText);
                    self.showToast(purrgeData.i18n.errorOccurred, true);
                }
            });
        },

        dropSingleTable: function(table, $btn) {
            var self = this;
            var originalText = $btn.text();
            $btn.prop('disabled', true).text('...');

            $.ajax({
                url: purrgeData.ajaxUrl,
                type: 'POST',
                dataType: 'json',
                data: {
                    action: 'purrge_drop_table',
                    table: table,
                    nonce: purrgeData.nonce
                },
                success: function(response) {
                    $btn.prop('disabled', false).text(originalText);
                    if (response.success && response.data) {
                        self.showToast(response.data.message);
                        self.tablesCache = response.data.tables_data.tables || [];
                        self.updateTableFilterCounts(self.tablesCache);
                        self.renderTablesRows();
                        self.runScan();
                    } else {
                        self.showToast(response.data ? response.data.message : purrgeData.i18n.errorOccurred, true);
                    }
                },
                error: function() {
                    $btn.prop('disabled', false).text(originalText);
                    self.showToast(purrgeData.i18n.errorOccurred, true);
                }
            });
        },

        saveSettings: function($form) {
            var self = this;
            var $submitBtn = $('#purrge-save-settings-btn');
            var originalText = $submitBtn.text();
            $submitBtn.prop('disabled', true).text('Saving...');

            var formData = $form.serializeArray();
            formData.push({ name: 'action', value: 'purrge_save_settings' });
            formData.push({ name: 'nonce', value: purrgeData.nonce });

            $.ajax({
                url: purrgeData.ajaxUrl,
                type: 'POST',
                dataType: 'json',
                data: formData,
                success: function(response) {
                    $submitBtn.prop('disabled', false).text(originalText);
                    if (response.success && response.data) {
                        self.showToast(response.data.message);
                        if (response.data.settings && response.data.settings.auto_schedule) {
                            var sched = response.data.settings.auto_schedule;
                            $('#purrge-stat-auto-schedule').text(sched.charAt(0).toUpperCase() + sched.slice(1));
                        }
                    } else {
                        self.showToast(purrgeData.i18n.errorOccurred, true);
                    }
                },
                error: function() {
                    $submitBtn.prop('disabled', false).text(originalText);
                    self.showToast(purrgeData.i18n.errorOccurred, true);
                }
            });
        }
    };

    $(document).ready(function() {
        PurrgeApp.init();
    });

})(jQuery);
