/**
 * Small browser helper for sending uploads to the consuming application's
 * authenticated PHP endpoint. It does not call the media component directly.
 *
 * Example:
 * import { uploadMedia, uploadMediaFiles } from './media-uploader.js';
 *
 * await uploadMedia(file, {
 *   url: '/dashboard/media/upload.php',
 *   csrfToken: window.csrfToken,
 *   onProgress: (percent) => console.log(percent)
 * });
 */

function sendFormData(formData, options) {
    const {
        url,
        headers = {},
        csrfToken = null,
        onProgress = null,
        timeout = 120000
    } = options;

    if (typeof url !== 'string' || url.trim() === '') {
        return Promise.reject(new Error('A valid upload endpoint URL is required.'));
    }

    return new Promise((resolve, reject) => {
        const xhr = new XMLHttpRequest();
        xhr.open('POST', url, true);
        xhr.withCredentials = true;
        xhr.timeout = timeout;
        xhr.setRequestHeader('Accept', 'application/json');

        Object.entries(headers).forEach(([name, value]) => {
            xhr.setRequestHeader(name, String(value));
        });

        if (csrfToken) {
            xhr.setRequestHeader('X-CSRF-Token', String(csrfToken));
        }

        xhr.upload.addEventListener('progress', (event) => {
            if (typeof onProgress === 'function' && event.lengthComputable) {
                const percentage = Math.round((event.loaded / event.total) * 100);
                onProgress(percentage, event.loaded, event.total);
            }
        });

        xhr.addEventListener('load', () => {
            let response;

            try {
                response = JSON.parse(xhr.responseText);
            } catch {
                reject(new Error('The upload endpoint returned an invalid JSON response.'));
                return;
            }

            if (xhr.status < 200 || xhr.status >= 300) {
                reject(new Error(response?.error || ('Upload request failed (HTTP ' + xhr.status + ').')));
                return;
            }

            resolve(response);
        });

        xhr.addEventListener('error', () => {
            reject(new Error('A network error interrupted the upload.'));
        });

        xhr.addEventListener('timeout', () => {
            reject(new Error('The upload request timed out.'));
        });

        xhr.addEventListener('abort', () => {
            reject(new Error('The upload request was cancelled.'));
        });

        xhr.send(formData);
    });
}

/**
 * Upload one File. PHP will receive it in $_FILES['image'] by default.
 *
 * @param {File} file
 * @param {{url: string, fieldName?: string, csrfToken?: string, headers?: object,
 *          onProgress?: Function, timeout?: number}} options
 */
export function uploadMedia(file, options) {
    if (!(file instanceof File)) {
        return Promise.reject(new TypeError('uploadMedia expects a browser File object.'));
    }

    const formData = new FormData();
    formData.append(options.fieldName || 'image', file, file.name);
    return sendFormData(formData, options);
}

/**
 * Upload multiple Files in one request. PHP will receive the grouped input in
 * $_FILES['images'] by default, ready for MediaUploadService::uploadMany().
 *
 * @param {File[]|FileList} files
 * @param {{url: string, fieldName?: string, csrfToken?: string, headers?: object,
 *          onProgress?: Function, timeout?: number}} options
 */
export function uploadMediaFiles(files, options) {
    const selectedFiles = Array.from(files || []);
    if (selectedFiles.length === 0 || selectedFiles.some((file) => !(file instanceof File))) {
        return Promise.reject(new TypeError('uploadMediaFiles expects one or more browser File objects.'));
    }

    const formData = new FormData();
    const fieldName = options.fieldName || 'images';

    selectedFiles.forEach((file) => {
        formData.append(fieldName + '[]', file, file.name);
    });

    return sendFormData(formData, options);
}
