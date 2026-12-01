<?php

namespace App\Http\Requests\CompanyAssets;

use App\Models\CompanyAsset;
use Illuminate\Foundation\Http\FormRequest;

class ChangeCompanyAssetStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        $asset = $this->route('asset');
        $ability = str_ends_with((string) $this->route()?->getName(), '.deactivate') ? 'deactivate' : 'reactivate';

        return $asset instanceof CompanyAsset && ($this->user()?->can($ability, $asset) ?? false);
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [];
    }
}
