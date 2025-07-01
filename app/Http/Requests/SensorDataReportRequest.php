<?php
// ABOUTME: 驗證來自Relay的感測器數據格式和完整性
// ABOUTME: 確保數據結構符合容器→儲能櫃→電池包的階層架構

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SensorDataReportRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true; // 暫時允許所有請求，後續可加入API token驗證
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'timestamp' => 'required|date_format:Y-m-d\TH:i:s.v\Z',
            'containerId' => 'required|string|max:50',
            'data' => 'required|array|min:1',
            'data.*.plcId' => 'required|string|max:50',
            'data.*.storageUnitId' => 'required|integer|min:1|max:10',
            'data.*.batteryPacks' => 'required|array|min:1',
            'data.*.batteryPacks.*.batteryPackId' => 'required|integer|min:1|max:22',
            'data.*.batteryPacks.*.temperature' => 'required|numeric|min:-50|max:1000',
            'data.*.batteryPacks.*.registerAddress' => 'required|integer|min:0|max:21',
            'data.*.batteryPacks.*.quality' => 'required|string|in:good,bad,uncertain'
        ];
    }

    /**
     * Get custom error messages for validation rules.
     */
    public function messages(): array
    {
        return [
            'timestamp.required' => '時間戳記為必填欄位',
            'timestamp.date_format' => '時間戳記格式不正確，應為 ISO 8601 格式',
            'containerId.required' => '容器ID為必填欄位',
            'containerId.string' => '容器ID必須為字串',
            'containerId.max' => '容器ID長度不能超過50個字元',
            'data.required' => '感測器數據為必填欄位',
            'data.array' => '感測器數據必須為陣列格式',
            'data.min' => '至少需要一筆感測器數據',
            'data.*.plcId.required' => 'PLC ID為必填欄位',
            'data.*.plcId.string' => 'PLC ID必須為字串',
            'data.*.storageUnitId.required' => '儲能櫃ID為必填欄位',
            'data.*.storageUnitId.integer' => '儲能櫃ID必須為整數',
            'data.*.storageUnitId.min' => '儲能櫃ID最小值為1',
            'data.*.storageUnitId.max' => '儲能櫃ID最大值為10',
            'data.*.batteryPacks.required' => '電池包數據為必填欄位',
            'data.*.batteryPacks.array' => '電池包數據必須為陣列格式',
            'data.*.batteryPacks.min' => '至少需要一筆電池包數據',
            'data.*.batteryPacks.*.batteryPackId.required' => '電池包ID為必填欄位',
            'data.*.batteryPacks.*.batteryPackId.integer' => '電池包ID必須為整數',
            'data.*.batteryPacks.*.batteryPackId.min' => '電池包ID最小值為1',
            'data.*.batteryPacks.*.batteryPackId.max' => '電池包ID最大值為22',
            'data.*.batteryPacks.*.temperature.required' => '溫度為必填欄位',
            'data.*.batteryPacks.*.temperature.numeric' => '溫度必須為數值',
            'data.*.batteryPacks.*.temperature.min' => '溫度最小值為-50°C',
            'data.*.batteryPacks.*.temperature.max' => '溫度最大值為1000°C',
            'data.*.batteryPacks.*.registerAddress.required' => '暫存器地址為必填欄位',
            'data.*.batteryPacks.*.registerAddress.integer' => '暫存器地址必須為整數',
            'data.*.batteryPacks.*.registerAddress.min' => '暫存器地址最小值為0',
            'data.*.batteryPacks.*.registerAddress.max' => '暫存器地址最大值為21',
            'data.*.batteryPacks.*.quality.required' => '數據品質為必填欄位',
            'data.*.batteryPacks.*.quality.in' => '數據品質必須為 good, bad 或 uncertain'
        ];
    }
}