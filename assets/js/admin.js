(function($){
    function setStatus($el, message, type) {
        if (!$el || !$el.length) {
            return;
        }
        $el.removeClass('is-error is-success');
        if (type === 'error') {
            $el.addClass('is-error');
        } else if (type === 'success') {
            $el.addClass('is-success');
        }
        $el.text(message || '').toggle(!!message);
    }

    function postSearchReplace(search, replace, $status, $button) {
        if (!search || !replace) {
            setStatus($status, 'Both values are required.', 'error');
            return;
        }

        setStatus($status, 'Search/replace started...', null);
        if ($button) {
            $button.prop('disabled', true);
        }

        $.post(bmmAdmin.ajaxUrl, {
            action: 'bmm_search_replace',
            nonce: bmmAdmin.nonce.search_replace,
            search: search,
            replace: replace
        })
            .done(function(response){
                if (response && response.success) {
                    var result = response.data && response.data.result ? response.data.result : null;
                    var message = response.data && response.data.message ? response.data.message : 'Search/replace completed.';
                    if (result) {
                        message += ' Tables: ' + result.tables + ', Rows: ' + result.rows + ', Changes: ' + result.changes + '.';
                    }
                    setStatus($status, message, 'success');
                } else {
                    var errorMsg = (response && response.data && response.data.message) ? response.data.message : 'Search/replace failed.';
                    setStatus($status, errorMsg, 'error');
                }
            })
            .fail(function(){
                setStatus($status, 'Search/replace failed.', 'error');
            })
            .always(function(){
                if ($button) {
                    $button.prop('disabled', false);
                }
            });
    }

    $(function(){
        if (!window.bmmAdmin) {
            return;
        }

        $('#bmm-export-search-replace').on('click', function(){
            var $button = $(this);
            var $status = $('#bmm-export-search-replace-status');
            postSearchReplace($('#bmm-export-search').val(), $('#bmm-export-replace').val(), $status, $button);
        });

        $('#bmm-save-excludes').on('click', function(){
            var $button = $(this);
            var $note = $('#bmm-save-excludes-note');

            $note.text('Saving...').show();
            $button.prop('disabled', true);

            $.post(bmmAdmin.ajaxUrl, {
                action: 'bmm_save_excludes',
                nonce: bmmAdmin.nonce.save_excludes,
                rules: $('#bmm-export-exclude-rules').val()
            })
                .done(function(response){
                    if (response && response.success) {
                        $note.text('Saved.');
                    } else {
                        $note.text('Save failed.');
                    }
                })
                .fail(function(){
                    $note.text('Save failed.');
                })
                .always(function(){
                    $button.prop('disabled', false);
                    setTimeout(function(){
                        $note.fadeOut(300);
                    }, 1200);
                });
        });

        $('#bmm-export-start').on('click', function(){
            var $button = $(this);
            var $status = $('#bmm-export-status');
            var $download = $('#bmm-export-download');

            $download.empty();
            setStatus($status, 'Export started...', null);
            $button.prop('disabled', true);

            $.post(bmmAdmin.ajaxUrl, {
                action: 'bmm_export',
                nonce: bmmAdmin.nonce.export,
                exclude_spam_comments: $('#bmm-opt-exclude-spam').is(':checked') ? '1' : '0',
                exclude_post_revisions: $('#bmm-opt-exclude-revisions').is(':checked') ? '1' : '0',
                exclude_media: $('#bmm-opt-exclude-media').is(':checked') ? '1' : '0',
                exclude_themes: $('#bmm-opt-exclude-themes').is(':checked') ? '1' : '0',
                exclude_inactive_themes: $('#bmm-opt-exclude-inactive-themes').is(':checked') ? '1' : '0',
                exclude_mu_plugins: $('#bmm-opt-exclude-mu-plugins').is(':checked') ? '1' : '0',
                exclude_plugins: $('#bmm-opt-exclude-plugins').is(':checked') ? '1' : '0',
                exclude_inactive_plugins: $('#bmm-opt-exclude-inactive-plugins').is(':checked') ? '1' : '0',
                exclude_cache: $('#bmm-opt-exclude-cache').is(':checked') ? '1' : '0',
                exclude_database: $('#bmm-opt-exclude-database').is(':checked') ? '1' : '0',
                exclude_rules: $('#bmm-export-exclude-rules').val()
            })
                .done(function(response){
                    if (response && response.success) {
                        var data = response.data || {};
                        var message = 'Export completed.';
                        if (data.size) {
                            message += ' File size: ' + data.size + '.';
                        }
                        setStatus($status, message, 'success');
                        if (data.download_url) {
                            var link = $('<a/>', {
                                href: data.download_url,
                                class: 'button button-secondary',
                                text: 'Download Export'
                            });
                            $download.html(link);
                        }
                    } else {
                        var errorMsg = (response && response.data && response.data.message) ? response.data.message : 'Export failed.';
                        setStatus($status, errorMsg, 'error');
                    }
                })
                .fail(function(){
                    setStatus($status, 'Export failed.', 'error');
                })
                .always(function(){
                    $button.prop('disabled', false);
                });
        });

        $('#bmm-import-start').on('click', function(){
            var $button = $(this);
            var $status = $('#bmm-import-status');
            var $backup = $('#bmm-import-backup-link');
            var fileInput = $('#bmm-import-file')[0];

            if (!fileInput || !fileInput.files || !fileInput.files.length) {
                setStatus($status, 'Please choose a zip file.', 'error');
                return;
            }

            $backup.empty();
            var formData = new FormData();
            formData.append('action', 'bmm_import');
            formData.append('nonce', bmmAdmin.nonce.import);
            formData.append('archive', fileInput.files[0]);
            formData.append('create_backup', $('#bmm-import-backup').is(':checked') ? '1' : '0');

            if ($('#bmm-import-apply-replace').is(':checked')) {
                formData.append('apply_replace', '1');
                formData.append('search', $('#bmm-import-search').val());
                formData.append('replace', $('#bmm-import-replace').val());
            }

            setStatus($status, 'Import started...', null);
            $button.prop('disabled', true);

            $.ajax({
                url: bmmAdmin.ajaxUrl,
                method: 'POST',
                data: formData,
                processData: false,
                contentType: false
            })
                .done(function(response){
                    if (response && response.success) {
                        var message = response.data && response.data.message ? response.data.message : 'Import completed.';
                        if (response.data && response.data.replace) {
                            var r = response.data.replace;
                            message += ' Search/replace changes: ' + r.changes + '.';
                        }
                        setStatus($status, message, 'success');
                        if (response.data && response.data.backup && response.data.backup.download_url) {
                            var link = $('<a/>', {
                                href: response.data.backup.download_url,
                                class: 'button button-secondary',
                                text: 'Download Backup'
                            });
                            $backup.html(link);
                        }
                    } else {
                        var errorMsg = (response && response.data && response.data.message) ? response.data.message : 'Import failed.';
                        setStatus($status, errorMsg, 'error');
                    }
                })
                .fail(function(){
                    setStatus($status, 'Import failed.', 'error');
                })
                .always(function(){
                    $button.prop('disabled', false);
                });
        });

        $('#bmm-backup-start').on('click', function(){
            var $button = $(this);
            var $status = $('#bmm-backup-status');
            var $download = $('#bmm-backup-download');

            $download.empty();
            setStatus($status, 'Backup started...', null);
            $button.prop('disabled', true);

            $.post(bmmAdmin.ajaxUrl, {
                action: 'bmm_create_backup',
                nonce: bmmAdmin.nonce.backup
            })
                .done(function(response){
                    if (response && response.success) {
                        var data = response.data || {};
                        var message = 'Backup completed.';
                        if (data.size) {
                            message += ' File size: ' + data.size + '.';
                        }
                        setStatus($status, message, 'success');
                        if (data.download_url) {
                            var link = $('<a/>', {
                                href: data.download_url,
                                class: 'button button-secondary',
                                text: 'Download Backup'
                            });
                            $download.html(link);
                        }
                    } else {
                        var errorMsg = (response && response.data && response.data.message) ? response.data.message : 'Backup failed.';
                        setStatus($status, errorMsg, 'error');
                    }
                })
                .fail(function(){
                    setStatus($status, 'Backup failed.', 'error');
                })
                .always(function(){
                    $button.prop('disabled', false);
                });
        });

        $('#bmm-import-pick').on('click', function(){
            $('#bmm-import-file').trigger('click');
        });

        $('#bmm-import-file').on('change', function(){
            var name = this.files && this.files[0] ? this.files[0].name : '';
            if (name) {
                $('#bmm-dropzone').addClass('has-file');
                $('#bmm-dropzone .bmm-dropzone-text').text(name);
            }
        });

        var $dropzone = $('#bmm-dropzone');
        $dropzone.on('dragover', function(event){
            event.preventDefault();
            $dropzone.addClass('is-dragover');
        });
        $dropzone.on('dragleave', function(){
            $dropzone.removeClass('is-dragover');
        });
        $dropzone.on('drop', function(event){
            event.preventDefault();
            $dropzone.removeClass('is-dragover');
            var files = event.originalEvent.dataTransfer.files;
            if (files && files.length) {
                $('#bmm-import-file')[0].files = files;
                $('#bmm-dropzone').addClass('has-file');
                $('#bmm-dropzone .bmm-dropzone-text').text(files[0].name);
            }
        });
    });
})(jQuery);
