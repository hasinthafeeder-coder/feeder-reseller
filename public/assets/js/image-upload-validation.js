(function () {
    'use strict';

    var MAX_IMAGE_BYTES = 2 * 1024 * 1024;

    function readDimensions(file) {
        return new Promise(function (resolve, reject) {
            var url = URL.createObjectURL(file);
            var image = new Image();

            image.onload = function () {
                var size = {
                    width: image.naturalWidth,
                    height: image.naturalHeight
                };
                URL.revokeObjectURL(url);
                resolve(size);
            };

            image.onerror = function () {
                URL.revokeObjectURL(url);
                reject(new Error('unreadable'));
            };

            image.src = url;
        });
    }

    function validateImageFile(file, options) {
        var settings = options || {};
        var allowedTypes = settings.allowedTypes || ['image/jpeg', 'image/png', 'image/webp'];
        var maxBytes = settings.maxBytes || MAX_IMAGE_BYTES;

        if (!file) {
            return Promise.resolve(null);
        }

        if (allowedTypes.indexOf(file.type) === -1) {
            return Promise.resolve(settings.typeMessage || 'File must be a JPG, PNG, or WebP image.');
        }

        if (file.size > maxBytes) {
            return Promise.resolve(settings.sizeMessage || 'Maximum file size is 2 MB.');
        }

        if (!settings.requireSquare) {
            return Promise.resolve(null);
        }

        return readDimensions(file).then(function (size) {
            if (size.width !== size.height) {
                return settings.ratioMessage || 'Image must use a 1:1 square aspect ratio.';
            }

            return null;
        }).catch(function () {
            return settings.typeMessage || 'File must be a valid image.';
        });
    }

    window.FeederImageUpload = {
        MAX_IMAGE_BYTES: MAX_IMAGE_BYTES,
        validateImageFile: validateImageFile
    };
})();
