/**
 * elFinder custom commands for File Manager Advanced
 */
(function ($) {
    $(document).ready(function () {
        if (typeof elFinder !== 'undefined' && elFinder.prototype && elFinder.prototype.commands) {

            // AFM-1088: open folder in new window — keep admin `page=`, strip OAuth QS,
            // pass target via afm_start (React rewrites #elf_ hashes). Do not edit library JS.
            if (elFinder.prototype.commands.opennew && !elFinder.prototype.commands.opennew._afmOpennewPatched) {
                var OrigOpennew = elFinder.prototype.commands.opennew;
                elFinder.prototype.commands.opennew = function () {
                    OrigOpennew.apply(this, arguments);
                    var origExec = this.exec;
                    this.exec = function (hashes) {
                        var dfrd = $.Deferred();
                        var files = this.files(hashes);
                        var opts = this.options || {};
                        var file, loc, url, win, params, q, dropKeys, k, i;

                        if (!(files.length === 1 && (file = files[0]) && file.mime === 'directory')) {
                            return dfrd.reject();
                        }

                        loc = window.location;
                        url = opts.url ? opts.url : loc.pathname;

                        try {
                            params = new URLSearchParams(loc.search || '');
                        } catch (err) {
                            params = null;
                        }

                        if (params) {
                            dropKeys = [
                                'onedrive_connected', 'onedrive_disconnected', 'onedrive_error',
                                'dropbox_connected', 'dropbox_disconnected', 'dropbox_error',
                                'googledrive_connected', 'googledrive_disconnected', 'googledrive_error',
                                'pcloud_connected', 'pcloud_disconnected', 'pcloud_error',
                                'redirect_hash', 'redirect_to', 'error_msg', 'code', 'state', 'afm_start'
                            ];
                            for (i = 0; i < dropKeys.length; i++) {
                                params.delete(dropKeys[i]);
                            }
                            k = params.get('action');
                            if (k && String(k).indexOf('disconnect-') === 0) {
                                params.delete('action');
                            }
                            q = params.toString();
                            if (q) {
                                url += (url.indexOf('?') >= 0 ? '&' : '?') + q;
                            }
                        } else if (opts.useOriginQuery) {
                            if (!url.match(/\?/)) {
                                url += loc.search;
                            } else if (loc.search) {
                                url += '&' + loc.search.substr(1);
                            }
                        }

                        url += (url.indexOf('?') >= 0 ? '&' : '?') + 'afm_start=' + encodeURIComponent(file.hash);
                        try {
                            sessionStorage.setItem('afm-pending-elf-hash', file.hash);
                        } catch (e) { /* ignore */ }
                        url = url.replace(/#.*$/, '') + '#/filemanager';
                        win = window.open(url, '_blank');
                        setTimeout(function () {
                            if (win) {
                                win.focus();
                            }
                        }, 1000);
                        return dfrd.resolve();
                    };
                    // Keep reference so linters/tools know origExec exists if needed later.
                    this._afmOrigOpennewExec = origExec;
                };
                elFinder.prototype.commands.opennew._afmOpennewPatched = true;
            }

            // AFM-989: paste.js blocks PHP via uploadMimeCheck (uploadDeny). Allow paste/copy
            // of existing PHP files; real uploads still go through the upload command checks.
            if (elFinder.prototype.commands.paste && !elFinder.prototype.commands.paste._afmPhpPastePatched) {
                var OrigPaste = elFinder.prototype.commands.paste;
                elFinder.prototype.commands.paste = function () {
                    OrigPaste.apply(this, arguments);
                    var origExec = this.exec;
                    this.exec = function (select, cOpts) {
                        var fm = this.fm;
                        var origCheck = fm.uploadMimeCheck;
                        fm.uploadMimeCheck = function (mime, target) {
                            if (mime && String(mime).toLowerCase().indexOf('php') !== -1) {
                                return true;
                            }
                            return origCheck.call(fm, mime, target);
                        };
                        var ret;
                        try {
                            ret = origExec.call(this, select, cOpts);
                        } catch (err) {
                            fm.uploadMimeCheck = origCheck;
                            throw err;
                        }
                        if (ret && typeof ret.always === 'function') {
                            ret.always(function () {
                                fm.uploadMimeCheck = origCheck;
                            });
                        } else {
                            fm.uploadMimeCheck = origCheck;
                        }
                        return ret;
                    };
                };
                elFinder.prototype.commands.paste._afmPhpPastePatched = true;
            }

            // Icon CSS
            var pluginUrl = (typeof afm_object !== 'undefined') ? afm_object.plugin_url : '';
            if (!pluginUrl) {
                // Try to find it from script src
                var script = $('script[src*="fma-elfinder-commands.js"]');
                if (script.length) {
                    pluginUrl = script.attr('src').split('application/assets/js/')[0];
                }
            }

            if (pluginUrl) {
                var iconStyle = `
                    <style id="fma-replace-icon">
                        .elfinder-button-icon-replace {
                            background-image: url(${pluginUrl}application/assets/images/replace.png) !important;
                            background-size: 16px !important;
                            background-repeat: no-repeat !important;
                            background-position: center !important;
                        }
                        .elfinder-contextmenu-icon-replace {
                            background-image: url(${pluginUrl}application/assets/images/replace.png) !important;
                            background-size: 16px !important;
                            background-repeat: no-repeat !important;
                            background-position: center !important;
                        }
                    </style>
                `;
                if ($('#fma-replace-icon').length === 0) {
                    $('head').append(iconStyle);
                }
            }

            // Translation
            var i18Obj = elFinder.prototype.i18 || elFinder.prototype.i18n;
            if (i18Obj) {
                // Ensure English is initialized if not present
                if (!i18Obj.en) {
                    i18Obj.en = { messages: {} };
                }
                for (var lang in i18Obj) {
                    if (i18Obj.hasOwnProperty(lang)) {
                        var msg = 'Replace';
                        // Add some common translations
                        if (lang === 'es') msg = 'Reemplazar';
                        if (lang === 'fr') msg = 'Remplacer';
                        if (lang === 'de') msg = 'Ersetzen';
                        if (lang === 'it') msg = 'Sostituisci';
                        if (lang === 'pt') msg = 'Substituir';
                        if (lang === 'ru') msg = 'Заменить';
                        if (lang === 'zh_CN') msg = '替换';

                        if (!i18Obj[lang].messages) {
                            i18Obj[lang].messages = {};
                        }
                        i18Obj[lang].messages.cmdreplace = msg;
                        i18Obj[lang].messages.replace = msg;
                    }
                }
            }

            // Replace command definition
            elFinder.prototype.commands.replace = function () {
                this.updateOnSelect = false;
                this.title = 'Replace';

                this.getstate = function (hashes) {
                    var fm = this.fm;
                    var sel = this.hashes(hashes);
                    var cnt = sel.length;

                    if (cnt !== 1) {
                        return -1;
                    }

                    var file = fm.file(sel[0]);
                    if (!file || file.mime === 'directory' || file.phash === null) {
                        return -1;
                    }

                    // AFM-989: hide Replace for PHP (and other write:false / locked files)
                    // shown to non-admins and shortcode guests — overwrite must stay blocked.
                    if (file.write === false || file.locked) {
                        return -1;
                    }
                    if (file.name && /\.(php\d?|phtml)$/i.test(file.name)) {
                        return -1;
                    }

                    return fm.isCommandEnabled('upload', sel[0]) ? 0 : -1;
                };

                this.exec = function (hashes) {
                    var fm = this.fm;
                    var sel = this.hashes(hashes);
                    var file = fm.file(sel[0]);
                    var dfrd = $.Deferred();

                    if (!file) {
                        return dfrd.reject();
                    }

                    // Hidden input must be in the DOM for some browsers to open the picker.
                    var input = $('<input type="file" />').css({
                        position: 'fixed',
                        left: '-9999px',
                        top: '0',
                        opacity: 0
                    }).appendTo('body');

                    input.on('change', function () {
                        var selectedFile = (this.files && this.files[0]) ? this.files[0] : null;
                        input.remove();

                        if (!selectedFile) {
                            return dfrd.reject();
                        }

                        // Prefer stock transport: type 'files' is required or checkFile
                        // treats data.files[0] as a URL string → "No files found for upload."
                        // renames:[] skips checkExists so our hashes map is not overwritten.
                        // hashes[fileHash]=name matches what PHP array_flip expects.
                        var uploadFile = selectedFile;
                        try {
                            uploadFile = new File([selectedFile], file.name, {
                                type: selectedFile.type || file.mime || '',
                                lastModified: selectedFile.lastModified
                            });
                        } catch (e) {
                            uploadFile = selectedFile;
                        }

                        var hashesMap = {};
                        hashesMap[sel[0]] = uploadFile.name;

                        fm.upload({
                            files: [uploadFile],
                            type: 'files',
                            target: file.phash,
                            hashes: hashesMap,
                            renames: []
                        }).done(function () {
                            fm.notify({
                                type: 'info',
                                msg: 'File replaced successfully!',
                                hide: 3000
                            });
                            dfrd.resolve();
                        }).fail(function (error) {
                            if (error) {
                                fm.error(error);
                            } else {
                                fm.notify({
                                    type: 'error',
                                    msg: 'Failed to replace file.',
                                    hide: 3000
                                });
                            }
                            dfrd.reject(error);
                        });
                    });

                    input.trigger('click');
                    return dfrd;
                };
            };

            // Function to add replace to context menu
            var addReplaceToContextMenu = function (opts) {
                if (opts && opts.contextmenu && opts.contextmenu.files) {
                    var filesMenu = opts.contextmenu.files;
                    if (filesMenu.indexOf('replace') === -1) {
                        var renameIdx = filesMenu.indexOf('rename');
                        if (renameIdx !== -1) {
                            filesMenu.splice(renameIdx + 1, 0, 'replace');
                        } else {
                            filesMenu.push('replace');
                        }
                    }
                }
            };

            // Add to context menu for ALL future instances (by modifying the prototype _options)
            if (elFinder && elFinder.prototype && elFinder.prototype._options) {
                addReplaceToContextMenu(elFinder.prototype._options);
            }

            // Also handle existing and new instances
            var setupInstance = function (fm) {
                if (fm && fm.options) {
                    addReplaceToContextMenu(fm.options);
                }

                // Get the translation based on current language
                var msg = 'Replace';
                var lang = fm.lang || (fm.options && fm.options.lang) || 'en';
                if (lang === 'es') msg = 'Reemplazar';
                if (lang === 'fr') msg = 'Remplacer';
                if (lang === 'de') msg = 'Ersetzen';
                if (lang === 'it') msg = 'Sostituisci';
                if (lang === 'pt') msg = 'Substituir';
                if (lang === 'ru') msg = 'Заменить';
                if (lang === 'zh_CN') msg = '替换';

                // Ensure instance has the translation (FORCE IT)
                if (fm && fm.messages) {
                    fm.messages.cmdreplace = msg;
                    fm.messages.replace = msg;
                }
                // Ensure the command title is capitalized
                if (fm && fm.commands && fm.commands.replace) {
                    fm.commands.replace.title = msg;
                }
            };

            // Apply to any elFinder instances that might already exist
            if (typeof elFinder !== 'undefined' && typeof elFinder.instances !== 'undefined') {
                $.each(elFinder.instances, function (id, fm) {
                    setupInstance(fm);
                });
            }

            // Hook into elFinder creation event to apply to new instances as they are created
            $(document).on('elfindercreate', function (event, fm) {
                setupInstance(fm);
            });
        }
    });
})(jQuery);
