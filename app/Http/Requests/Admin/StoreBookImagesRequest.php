<?php

namespace App\Http\Requests\Admin;

use App\Services\BookGalleryService;
use Illuminate\Foundation\Http\FormRequest;

class StoreBookImagesRequest extends FormRequest
{
    public function authorize(): bool
    {
        // The route sits in the ['auth', 'isAdmin'] group, as with every other
        // Admin request in this namespace.
        return true;
    }

    public function rules(): array
    {
        return [
            'images'   => 'required|array|min:1|max:' . BookGalleryService::MAX_IMAGES,
            // Same pair of rules the cover uses: `mimes` checks the extension,
            // `mimetypes` the sniffed content type, so a .webp-renamed PHP file
            // fails both.
            'images.*' => 'image|mimes:jpeg,png,jpg,gif,webp|mimetypes:image/jpeg,image/png,image/gif,image/webp|max:2048',
        ];
    }

    public function messages(): array
    {
        return [
            // Overshooting post_max_size hands PHP an empty $_POST/$_FILES, so
            // the failure surfaces here as "images is required". Say what it
            // actually means instead.
            'images.required'  => 'لم تصل أي صورة — تأكد أن حجم كل ملف أقل من 2 ميغابايت.',
            'images.max'       => 'لا يمكن رفع أكثر من ' . BookGalleryService::MAX_IMAGES . ' صور في المرة.',
            'images.*.image'   => 'الملف ليس صورة صالحة.',
            'images.*.mimes'   => 'الصيغ المدعومة: JPG, PNG, GIF, WebP.',
            'images.*.mimetypes' => 'الصيغ المدعومة: JPG, PNG, GIF, WebP.',
            'images.*.max'     => 'كل صورة يجب أن تكون أقل من 2 ميغابايت.',
        ];
    }
}
