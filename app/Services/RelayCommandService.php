<?php
// ABOUTME: 負責向 Relay 發送控制指令的服務
// ABOUTME: 處理 HTTP 通訊、指令格式化與回應處理

namespace App\Services;

use App\Models\BatteryPack;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\RequestException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Cache;

class RelayCommandService
{
    private Client $httpClient;
    private string $relayBaseUrl;
    private ?string $apiToken;
    private int $timeout;

    public function __construct()
    {
        $this->httpClient = new Client();
        $this->relayBaseUrl = config('services.relay.base_url', 'http://localhost:3001');
        $this->apiToken = config('services.relay.api_token');
        $this->timeout = config('services.relay.timeout', 10);
    }

    /**
     * 發送電磁閥控制指令
     */
    public function sendValveControl(BatteryPack $batteryPack, string $action): array
    {
        $storageUnit = $batteryPack->storageUnit;
        
        $command = [
            'plcId' => $storageUnit->plc_id,
            'batteryPackId' => $batteryPack->pack_number,
            'coilAddress' => $batteryPack->valve_coil,
            'action' => $action,
            'timestamp' => now()->toISOString()
        ];

        Log::info('Sending valve control command to relay', [
            'command' => $command,
            'relay_url' => $this->relayBaseUrl
        ]);

        try {
            $response = $this->httpClient->post(
                $this->relayBaseUrl . '/api/command/valve-control',
                [
                    'json' => $command,
                    'timeout' => $this->timeout,
                    'headers' => $this->getHeaders()
                ]
            );

            $responseData = json_decode($response->getBody()->getContents(), true);
            
            Log::info('Valve control command successful', [
                'command' => $command,
                'response' => $responseData,
                'status_code' => $response->getStatusCode()
            ]);
            
            return [
                'success' => true,
                'command' => $command,
                'response' => $responseData,
                'executed_at' => $responseData['executedAt'] ?? now()->toISOString(),
                'status_code' => $response->getStatusCode()
            ];

        } catch (RequestException $e) {
            $errorData = [
                'command' => $command,
                'error' => $e->getMessage(),
                'status_code' => $e->getResponse()?->getStatusCode()
            ];

            if ($e->hasResponse()) {
                $errorBody = $e->getResponse()->getBody()->getContents();
                $errorData['response_body'] = $errorBody;
            }

            Log::error('Relay valve control command failed', $errorData);

            return [
                'success' => false,
                'command' => $command,
                'error' => $e->getMessage(),
                'executed_at' => now()->toISOString(),
                'status_code' => $e->getResponse()?->getStatusCode()
            ];
        } catch (\Exception $e) {
            Log::error('Unexpected error in valve control', [
                'command' => $command,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            return [
                'success' => false,
                'command' => $command,
                'error' => $e->getMessage(),
                'executed_at' => now()->toISOString()
            ];
        }
    }

    /**
     * 發送緊急停機指令
     */
    public function sendEmergencyShutdown(int $storageUnitId): array
    {
        $command = [
            'storageUnitId' => $storageUnitId,
            'action' => 'emergency_shutdown',
            'timestamp' => now()->toISOString()
        ];

        Log::critical('Sending emergency shutdown command to relay', [
            'command' => $command
        ]);

        try {
            $response = $this->httpClient->post(
                $this->relayBaseUrl . '/api/command/emergency-shutdown',
                [
                    'json' => $command,
                    'timeout' => $this->timeout,
                    'headers' => $this->getHeaders()
                ]
            );

            $responseData = json_decode($response->getBody()->getContents(), true);
            
            Log::critical('Emergency shutdown command successful', [
                'command' => $command,
                'response' => $responseData
            ]);
            
            return [
                'success' => true,
                'command' => $command,
                'response' => $responseData,
                'executed_at' => $responseData['executedAt'] ?? now()->toISOString()
            ];

        } catch (RequestException $e) {
            Log::critical('Emergency shutdown command failed', [
                'command' => $command,
                'error' => $e->getMessage()
            ]);

            return [
                'success' => false,
                'command' => $command,
                'error' => $e->getMessage(),
                'executed_at' => now()->toISOString()
            ];
        }
    }

    /**
     * 檢查 Relay 健康狀態
     */
    public function checkRelayHealth(): array
    {
        $cacheKey = 'relay_health_check';
        
        // 檢查快取，避免頻繁檢查
        $cachedResult = Cache::get($cacheKey);
        if ($cachedResult) {
            return $cachedResult;
        }

        try {
            $startTime = microtime(true);
            
            $response = $this->httpClient->get(
                $this->relayBaseUrl . '/health',
                [
                    'timeout' => 5,
                    'headers' => $this->getHeaders()
                ]
            );

            $responseTime = (microtime(true) - $startTime) * 1000; // 轉換為毫秒
            $responseData = json_decode($response->getBody()->getContents(), true);

            $result = [
                'status' => 'online',
                'response_time_ms' => round($responseTime, 2),
                'relay_data' => $responseData,
                'checked_at' => now()->toISOString()
            ];

            // 快取結果 30 秒
            Cache::put($cacheKey, $result, 30);
            
            return $result;

        } catch (RequestException $e) {
            $result = [
                'status' => 'offline',
                'error' => $e->getMessage(),
                'status_code' => $e->getResponse()?->getStatusCode(),
                'checked_at' => now()->toISOString()
            ];

            Log::warning('Relay health check failed', $result);
            
            // 快取失敗結果 10 秒，避免頻繁重試
            Cache::put($cacheKey, $result, 10);
            
            return $result;
        }
    }

    /**
     * 批量發送閥控制指令
     */
    public function batchValveControl(array $commands): array
    {
        $results = [];
        $successCount = 0;
        $failureCount = 0;

        foreach ($commands as $commandData) {
            $result = $this->sendValveControl(
                $commandData['batteryPack'], 
                $commandData['action']
            );
            
            $results[] = $result;
            
            if ($result['success']) {
                $successCount++;
            } else {
                $failureCount++;
            }
        }

        Log::info('Batch valve control completed', [
            'total_commands' => count($commands),
            'success_count' => $successCount,
            'failure_count' => $failureCount
        ]);

        return [
            'results' => $results,
            'summary' => [
                'total' => count($commands),
                'success' => $successCount,
                'failures' => $failureCount
            ]
        ];
    }

    /**
     * 取得HTTP請求標頭
     */
    private function getHeaders(): array
    {
        $headers = [
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
            'User-Agent' => 'Laravel-FireSafety-API/1.0'
        ];

        if ($this->apiToken) {
            $headers['Authorization'] = 'Bearer ' . $this->apiToken;
        }

        return $headers;
    }

    /**
     * 測試與 Relay 的連接
     */
    public function testConnection(): array
    {
        $startTime = microtime(true);
        
        try {
            $response = $this->httpClient->get(
                $this->relayBaseUrl . '/health',
                [
                    'timeout' => 3,
                    'headers' => $this->getHeaders()
                ]
            );

            $responseTime = (microtime(true) - $startTime) * 1000;
            
            return [
                'success' => true,
                'response_time_ms' => round($responseTime, 2),
                'status_code' => $response->getStatusCode(),
                'relay_url' => $this->relayBaseUrl
            ];

        } catch (\Exception $e) {
            return [
                'success' => false,
                'error' => $e->getMessage(),
                'relay_url' => $this->relayBaseUrl,
                'response_time_ms' => round((microtime(true) - $startTime) * 1000, 2)
            ];
        }
    }

    /**
     * 設定 Relay 服務 URL (主要用於測試)
     */
    public function setRelayBaseUrl(string $url): void
    {
        $this->relayBaseUrl = rtrim($url, '/');
    }
}