/**
 * Mixin on Magento_Ui/js/form/element/file-uploader.
 * Appends webp and avif to the allowedExtensions list for any admin uploader that
 * already accepts at least one image extension. This updates the client-side
 * validate-file-type check so the browser picker and drop-zone both accept modern formats.
 */
define([], function () {
    'use strict';

    var IMAGE_EXTS = /\b(jpe?g|png|gif|bmp|tiff|svg)\b/i;

    return function (FileUploader) {
        return FileUploader.extend({
            initialize: function () {
                var exts = this.allowedExtensions;

                if (typeof exts === 'string' && exts.length && IMAGE_EXTS.test(exts)) {
                    var parts = exts.split(/\s+/).filter(Boolean);

                    if (parts.indexOf('webp') === -1) {
                        parts.push('webp');
                    }
                    if (parts.indexOf('avif') === -1) {
                        parts.push('avif');
                    }
                    this.allowedExtensions = parts.join(' ');
                }

                return this._super();
            }
        });
    };
});
