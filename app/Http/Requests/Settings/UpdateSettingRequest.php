<?php

namespace App\Http\Requests\Settings;

use App\Http\Requests\BaseRequest;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Contracts\Validation\Validator;

class UpdateSettingRequest extends BaseRequest
{
    /**
     * Determine if the user is authorized to make this request.
     *
     * @return bool
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules()
    {
        return [
            'site_title'            => ['nullable'],
            'browser_icon'          => ['nullable', 'image', 'mimes:jpeg,png,jpg,gif,svg'],
            'company_logo'          => ['nullable', 'image', 'mimes:jpeg,png,jpg,gif,svg'],
            'company_logo_footer'   => ['nullable', 'image', 'mimes:jpeg,png,jpg,gif'],
            'green_background'      => ['nullable', 'image', 'mimes:jpeg,png,jpg,gif,svg'],
            'Beige_background'      => ['nullable', 'image', 'mimes:jpeg,png,jpg,gif,svg'],

            'email'                 => ['nullable', 'max:255'],
            'phone'                 => ['nullable'],
            'whatsapp'              => ['nullable'],
            'linkedin'              => ['nullable', 'max:255'],
            'facebook'              => ['nullable', 'max:255'],
            // 'telegram'              => ['required', 'max:255'],
            'instagram'             => ['nullable', 'max:255'],
            'twitter'               => ['nullable', 'max:255'],
            'address'               => ['nullable', 'max:255'],
            'address1'               => ['nullable', 'max:255'],
            'web_address'           => ['nullable', 'max:255'],
            'map_embed'             => ['nullable'],
            'site_description'      => ['nullable', 'max:255'],
            'top_header_description' => ['nullable', 'max:255'],
            'hours_part1' => ['nullable', 'max:255'],
            'hours_part2' => ['nullable', 'max:255'],
            // The Google badge on the homepage. Copied from Google by hand;
            // nothing fetches them.
            'google_rating'       => ['nullable', 'numeric', 'between:1,5'],
            'google_review_count' => ['nullable', 'integer', 'min:0', 'max:10000000'],


        ];
    }
}
