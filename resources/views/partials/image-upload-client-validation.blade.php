<script src="{{ asset('assets/js/image-upload-validation.js') }}"></script>
<script>
    (function () {
        function allowedTypes(input) {
            return (input.getAttribute('data-image-allowed-types') || 'image/jpeg,image/png,image/webp')
                .split(',')
                .map(function (value) { return value.trim(); })
                .filter(Boolean);
        }

        function errorHost(input) {
            var host = input.parentElement && input.parentElement.querySelector('.image-upload-client-error');

            if (host) {
                return host;
            }

            host = document.createElement('div');
            host.className = 'image-upload-client-error text-danger fs-13 mt-1';
            host.setAttribute('role', 'alert');
            input.insertAdjacentElement('afterend', host);

            return host;
        }

        function setError(input, message) {
            var host = errorHost(input);
            host.textContent = message || '';
            input.classList.toggle('is-invalid', Boolean(message));
        }

        async function validateInput(input) {
            var files = Array.from(input.files || []);
            var allowPdf = input.getAttribute('data-allow-pdf') === '1';
            var pdfMaxBytes = Number(input.getAttribute('data-pdf-max-bytes') || (10 * 1024 * 1024));
            var requireSquare = input.getAttribute('data-image-require-square') === '1';

            for (var i = 0; i < files.length; i += 1) {
                var file = files[i];

                if (allowPdf && (file.type === 'application/pdf' || /\.pdf$/i.test(file.name))) {
                    if (file.size > pdfMaxBytes) {
                        return 'PDF files must be ' + Math.round(pdfMaxBytes / (1024 * 1024)) + ' MB or smaller.';
                    }
                    continue;
                }

                var errorMessage = await window.FeederImageUpload.validateImageFile(file, {
                    allowedTypes: allowedTypes(input),
                    requireSquare: requireSquare,
                    typeMessage: input.getAttribute('data-image-type-message') || 'File must be a supported image type.',
                    sizeMessage: input.getAttribute('data-image-size-message') || 'Maximum file size is 2 MB.',
                    ratioMessage: input.getAttribute('data-image-ratio-message') || 'Image must use a 1:1 square aspect ratio.'
                });

                if (errorMessage) {
                    return errorMessage;
                }
            }

            return null;
        }

        document.querySelectorAll('[data-image-upload-validate]').forEach(function (input) {
            input.addEventListener('change', async function () {
                var message = await validateInput(input);

                if (message) {
                    input.value = '';
                    setError(input, message);
                    input.dispatchEvent(new CustomEvent('feeder-image-upload-rejected'));
                    return;
                }

                setError(input, '');
            });

            var form = input.form;

            if (form && !form.dataset.imageUploadBound) {
                form.dataset.imageUploadBound = '1';
                form.addEventListener('submit', async function (event) {
                    var fields = form.querySelectorAll('[data-image-upload-validate]');

                    for (var i = 0; i < fields.length; i += 1) {
                        var message = await validateInput(fields[i]);

                        if (message) {
                            event.preventDefault();
                            setError(fields[i], message);
                            fields[i].focus();
                            return;
                        }
                    }
                });
            }
        });
    })();
</script>
