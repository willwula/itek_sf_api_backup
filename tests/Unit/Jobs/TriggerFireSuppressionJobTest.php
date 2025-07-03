<?php
// ABOUTME: TriggerFireSuppressionJob 測試，驗證滅火系統非同步執行的完整流程
// ABOUTME: 測試涵蓋電磁閥控制、結果記錄、錯誤處理和緊急通知

namespace Tests\Unit\Jobs;

use Tests\TestCase;
use App\Jobs\TriggerFireSuppressionJob;
use App\Models\Container;
use App\Models\StorageUnit;
use App\Models\BatteryPack;
use App\Models\Alert;
use App\Models\ControlAction;
use App\Services\RelayCommandService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Carbon\Carbon;
use Mockery;

class TriggerFireSuppressionJobTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    private function createControlAction(): ControlAction
    {
        $container = Container::factory()->create(['container_id' => 'CONTAINER_001']);
        $storageUnit = StorageUnit::factory()
            ->forContainer($container)
            ->withUnitId('UNIT_001')
            ->create(['plc_id' => 'PLC_001']);
        $batteryPack = BatteryPack::factory()
            ->forStorageUnit($storageUnit)
            ->withPackNumber(1)
            ->create();
        $alert = Alert::factory()
            ->forBatteryPack($batteryPack)
            ->critical()
            ->active()
            ->create(['temperature' => 245.0]);
        
        return ControlAction::factory()
            ->forAlertAndBatteryPack($alert, $batteryPack)
            ->fireSuppression()
            ->create();
    }

    public function test_job_can_be_created_with_control_action(): void
    {
        $controlAction = $this->createControlAction();
        
        $job = new TriggerFireSuppressionJob($controlAction);
        
        $this->assertInstanceOf(TriggerFireSuppressionJob::class, $job);
        $this->assertEquals(30, $job->timeout);
        $this->assertEquals(2, $job->tries);
        $this->assertEquals(1, $job->maxExceptions);
    }

    public function test_job_executes_fire_suppression_successfully(): void
    {
        $controlAction = $this->createControlAction();
        
        // Mock RelayCommandService
        $relayService = Mockery::mock(RelayCommandService::class);
        
        $expectedResult = [
            'success' => true,
            'command' => [
                'plcId' => 'PLC_001',
                'batteryPackId' => 1,
                'coilAddress' => $controlAction->batteryPack->valve_coil,
                'action' => 'open'
            ],
            'response' => [
                'status' => 'valve_opened',
                'timestamp' => '2025-07-03T12:00:00.000Z'
            ],
            'executed_at' => '2025-07-03T12:00:00.000Z'
        ];
        
        $relayService->shouldReceive('sendValveControl')
            ->once()
            ->with(Mockery::type(BatteryPack::class), 'open')
            ->andReturn($expectedResult);
        
        // Mock logging expectations
        Log::shouldReceive('critical')
            ->once()
            ->with('Executing fire suppression command', Mockery::type('array'));
            
        Log::shouldReceive('critical')
            ->once()
            ->with('Fire suppression activated successfully', Mockery::type('array'));
            
        Log::shouldReceive('channel')
            ->once()
            ->with('audit')
            ->andReturnSelf();
            
        Log::shouldReceive('info')
            ->once()
            ->with('FIRE_SUPPRESSION_SUCCESS', Mockery::type('array'));
        
        // Execute job
        $job = new TriggerFireSuppressionJob($controlAction);
        $job->handle($relayService);
        
        // Verify control action was updated
        $controlAction->refresh();
        $this->assertEquals('executed', $controlAction->status);
        $this->assertNotNull($controlAction->command_sent);
        $this->assertNotNull($controlAction->response_received);
        $this->assertNotNull($controlAction->executed_at);
    }

    public function test_job_handles_fire_suppression_failure(): void
    {
        $controlAction = $this->createControlAction();
        
        $relayService = Mockery::mock(RelayCommandService::class);
        
        $failureResult = [
            'success' => false,
            'command' => [
                'plcId' => 'PLC_001',
                'batteryPackId' => 1,
                'action' => 'open'
            ],
            'error' => 'PLC communication timeout',
            'executed_at' => '2025-07-03T12:00:00.000Z'
        ];
        
        $relayService->shouldReceive('sendValveControl')
            ->once()
            ->with(Mockery::type(BatteryPack::class), 'open')
            ->andReturn($failureResult);
        
        // Mock logging expectations
        Log::shouldReceive('critical')
            ->once()
            ->with('Executing fire suppression command', Mockery::type('array'));
            
        Log::shouldReceive('critical')
            ->once()
            ->with('Fire suppression activation failed', Mockery::type('array'));
            
        Log::shouldReceive('channel')
            ->once()
            ->with('audit')
            ->andReturnSelf();
            
        Log::shouldReceive('error')
            ->once()
            ->with('FIRE_SUPPRESSION_FAILURE', Mockery::type('array'));
        
        $job = new TriggerFireSuppressionJob($controlAction);
        $job->handle($relayService);
        
        // Verify control action was updated with failure
        $controlAction->refresh();
        $this->assertEquals('failed', $controlAction->status);
        
        $responseData = json_decode($controlAction->response_received, true);
        $this->assertEquals('PLC communication timeout', $responseData);
    }

    public function test_job_handles_exception_during_execution(): void
    {
        $controlAction = $this->createControlAction();
        
        $relayService = Mockery::mock(RelayCommandService::class);
        
        $relayService->shouldReceive('sendValveControl')
            ->once()
            ->with(Mockery::type(BatteryPack::class), 'open')
            ->andThrow(new \Exception('Network connection failed'));
        
        // Mock logging expectations
        Log::shouldReceive('critical')
            ->once()
            ->with('Executing fire suppression command', Mockery::type('array'));
            
        Log::shouldReceive('critical')
            ->once()
            ->with('Fire suppression job exception', Mockery::type('array'));
        
        $job = new TriggerFireSuppressionJob($controlAction);
        
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Network connection failed');
        
        $job->handle($relayService);
        
        // Verify control action was updated with exception
        $controlAction->refresh();
        $this->assertEquals('failed', $controlAction->status);
        $this->assertNotNull($controlAction->executed_at);
        
        $responseData = json_decode($controlAction->response_received, true);
        $this->assertEquals('Network connection failed', $responseData['error']);
        $this->assertEquals('Exception', $responseData['exception']);
    }

    public function test_job_failed_method_handles_permanent_failure(): void
    {
        $controlAction = $this->createControlAction();
        
        // Mock logging expectations
        Log::shouldReceive('critical')
            ->once()
            ->with('Fire suppression job failed permanently', Mockery::type('array'));
            
        Log::shouldReceive('critical')
            ->once()
            ->with('EMERGENCY_NOTIFICATION_TRIGGERED', Mockery::type('array'));
        
        $job = new TriggerFireSuppressionJob($controlAction);
        $exception = new \Exception('Permanent failure after retries');
        
        $job->failed($exception);
        
        // Verify control action was updated
        $controlAction->refresh();
        $this->assertEquals('failed', $controlAction->status);
        
        $responseData = json_decode($controlAction->response_received, true);
        $this->assertEquals('Permanent failure after retries', $responseData['final_error']);
        $this->assertArrayHasKey('failed_at', $responseData);
    }

    public function test_job_logs_execution_details(): void
    {
        $controlAction = $this->createControlAction();
        
        $relayService = Mockery::mock(RelayCommandService::class);
        
        $relayService->shouldReceive('sendValveControl')
            ->once()
            ->with(Mockery::type(BatteryPack::class), 'open')
            ->andReturn([
                'success' => true,
                'command' => ['action' => 'open'],
                'response' => ['status' => 'opened'],
                'executed_at' => '2025-07-03T12:00:00.000Z'
            ]);
        
        // Verify specific log content
        Log::shouldReceive('critical')
            ->once()
            ->with('Executing fire suppression command', Mockery::on(function ($data) use ($controlAction) {
                return $data['control_action_id'] === $controlAction->id &&
                       $data['alert_id'] === $controlAction->alert->id &&
                       $data['battery_pack_id'] === $controlAction->batteryPack->id &&
                       $data['temperature'] === 245.0;
            }));
            
        Log::shouldReceive('critical')
            ->once()
            ->with('Fire suppression activated successfully', Mockery::on(function ($data) use ($controlAction) {
                return $data['control_action_id'] === $controlAction->id &&
                       $data['battery_pack_id'] === $controlAction->batteryPack->id &&
                       $data['alert_id'] === $controlAction->alert->id &&
                       array_key_exists('execution_time_ms', $data);
            }));
            
        Log::shouldReceive('channel')->with('audit')->andReturnSelf();
        Log::shouldReceive('info')->with('FIRE_SUPPRESSION_SUCCESS', Mockery::type('array'));
        
        $job = new TriggerFireSuppressionJob($controlAction);
        $job->handle($relayService);
        
        // Verify the job executed successfully and logs were called
        $this->assertTrue(true);
    }

    public function test_job_handles_multiple_critical_alerts_scenario(): void
    {
        $controlAction = $this->createControlAction();
        $storageUnit = $controlAction->batteryPack->storageUnit;
        
        // Create additional battery packs with critical alerts
        for ($i = 2; $i <= 4; $i++) {
            $batteryPack = BatteryPack::factory()
                ->forStorageUnit($storageUnit)
                ->withPackNumber($i)
                ->create();
            Alert::factory()
                ->forBatteryPack($batteryPack)
                ->critical()
                ->active()
                ->create();
        }
        
        $relayService = Mockery::mock(RelayCommandService::class);
        
        $relayService->shouldReceive('sendValveControl')
            ->once()
            ->with(Mockery::type(BatteryPack::class), 'open')
            ->andReturn([
                'success' => false,
                'command' => ['action' => 'open'],
                'error' => 'Valve control failed',
                'executed_at' => '2025-07-03T12:00:00.000Z'
            ]);
        
        // Mock logging for failure scenario with multiple alerts
        Log::shouldReceive('critical')->twice(); // Execute and failure logs
        Log::shouldReceive('critical')
            ->once()
            ->with('Multiple critical alerts detected, considering unit shutdown', Mockery::on(function ($data) use ($storageUnit) {
                return $data['storage_unit_id'] === $storageUnit->id &&
                       $data['critical_alerts_count'] >= 3;
            }));
            
        Log::shouldReceive('channel')->with('audit')->andReturnSelf();
        Log::shouldReceive('error')->with('FIRE_SUPPRESSION_FAILURE', Mockery::type('array'));
        
        $job = new TriggerFireSuppressionJob($controlAction);
        $job->handle($relayService);
        
        // Verify the job handled multiple alerts scenario correctly
        $this->assertTrue(true);
    }

    public function test_job_calculates_execution_time(): void
    {
        $controlAction = $this->createControlAction();
        
        $relayService = Mockery::mock(RelayCommandService::class);
        
        $relayService->shouldReceive('sendValveControl')
            ->once()
            ->with(Mockery::type(BatteryPack::class), 'open')
            ->andReturn([
                'success' => true,
                'command' => ['action' => 'open'],
                'response' => ['status' => 'opened'],
                'executed_at' => '2025-07-03T12:00:00.000Z'
            ]);
        
        Log::shouldReceive('critical')->twice();
        Log::shouldReceive('channel')->with('audit')->andReturnSelf();
        Log::shouldReceive('info')->with('FIRE_SUPPRESSION_SUCCESS', Mockery::type('array'));
        
        $job = new TriggerFireSuppressionJob($controlAction);
        $job->handle($relayService);
        
        // Verify execution time was stored correctly
        $controlAction->refresh();
        $this->assertNotNull($controlAction->executed_at);
        
        // Check that the timestamp matches (with precision tolerance)
        $expected = Carbon::parse('2025-07-03T12:00:00.000Z');
        $this->assertTrue($controlAction->executed_at->equalTo($expected));
    }

    public function test_job_has_correct_queue_configuration(): void
    {
        $controlAction = $this->createControlAction();
        
        $job = new TriggerFireSuppressionJob($controlAction);
        
        // Test job properties
        $this->assertEquals(30, $job->timeout);
        $this->assertEquals(2, $job->tries);
        $this->assertEquals(1, $job->maxExceptions);
    }

    public function test_job_tags_are_properly_set(): void
    {
        $controlAction = $this->createControlAction();
        
        $job = new TriggerFireSuppressionJob($controlAction);
        
        $tags = $job->tags();
        
        $this->assertContains('fire-suppression', $tags);
        $this->assertContains('critical', $tags);
        $this->assertContains('control-action:' . $controlAction->id, $tags);
        $this->assertContains('battery-pack:' . $controlAction->battery_pack_id, $tags);
    }

    public function test_job_audit_logging_success(): void
    {
        $controlAction = $this->createControlAction();
        
        $relayService = Mockery::mock(RelayCommandService::class);
        
        $result = [
            'success' => true,
            'command' => ['plcId' => 'PLC_001', 'action' => 'open'],
            'response' => ['status' => 'valve_opened'],
            'executed_at' => '2025-07-03T12:00:00.000Z'
        ];
        
        $relayService->shouldReceive('sendValveControl')
            ->once()
            ->with(Mockery::type(BatteryPack::class), 'open')
            ->andReturn($result);
        
        Log::shouldReceive('critical')->twice();
        
        // Verify audit log content
        Log::shouldReceive('channel')
            ->once()
            ->with('audit')
            ->andReturnSelf();
            
        Log::shouldReceive('info')
            ->once()
            ->with('FIRE_SUPPRESSION_SUCCESS', Mockery::on(function ($data) use ($controlAction) {
                return $data['control_action_id'] === $controlAction->id &&
                       $data['alert_id'] === $controlAction->alert->id &&
                       $data['battery_pack_id'] === $controlAction->batteryPack->id &&
                       $data['temperature'] === 245.0 &&
                       $data['executed_at'] === '2025-07-03T12:00:00.000Z';
            }));
        
        $job = new TriggerFireSuppressionJob($controlAction);
        $job->handle($relayService);
        
        // Verify audit logging was called correctly
        $this->assertTrue(true);
    }

    public function test_job_audit_logging_failure(): void
    {
        $controlAction = $this->createControlAction();
        
        $relayService = Mockery::mock(RelayCommandService::class);
        
        $result = [
            'success' => false,
            'command' => ['plcId' => 'PLC_001', 'action' => 'open'],
            'error' => 'PLC communication timeout',
            'executed_at' => '2025-07-03T12:00:00.000Z'
        ];
        
        $relayService->shouldReceive('sendValveControl')
            ->once()
            ->with(Mockery::type(BatteryPack::class), 'open')
            ->andReturn($result);
        
        Log::shouldReceive('critical')->twice();
        
        // Verify audit error log
        Log::shouldReceive('channel')
            ->once()
            ->with('audit')
            ->andReturnSelf();
            
        Log::shouldReceive('error')
            ->once()
            ->with('FIRE_SUPPRESSION_FAILURE', Mockery::on(function ($data) use ($controlAction) {
                return $data['control_action_id'] === $controlAction->id &&
                       $data['alert_id'] === $controlAction->alert->id &&
                       $data['battery_pack_id'] === $controlAction->batteryPack->id &&
                       $data['temperature'] === 245.0 &&
                       $data['error'] === 'PLC communication timeout' &&
                       $data['failed_at'] === '2025-07-03T12:00:00.000Z';
            }));
        
        $job = new TriggerFireSuppressionJob($controlAction);
        $job->handle($relayService);
        
        // Verify audit failure logging was called correctly
        $this->assertTrue(true);
    }

    public function test_job_emergency_notification_triggered(): void
    {
        $controlAction = $this->createControlAction();
        
        $job = new TriggerFireSuppressionJob($controlAction);
        $exception = new \Exception('Critical system failure');
        
        // Verify emergency notification log
        Log::shouldReceive('critical')
            ->once()
            ->with('Fire suppression job failed permanently', Mockery::type('array'));
            
        Log::shouldReceive('critical')
            ->once()
            ->with('EMERGENCY_NOTIFICATION_TRIGGERED', Mockery::on(function ($data) use ($controlAction) {
                return $data['reason'] === 'fire_suppression_job_failed' &&
                       $data['control_action_id'] === $controlAction->id &&
                       $data['alert_id'] === $controlAction->alert->id &&
                       $data['battery_pack_id'] === $controlAction->batteryPack->id &&
                       $data['temperature'] === 245.0 &&
                       $data['exception'] === 'Critical system failure';
            }));
        
        $job->failed($exception);
        
        // Verify emergency notification was triggered
        $this->assertTrue(true);
    }

    public function test_job_handles_null_execution_time(): void
    {
        $controlAction = $this->createControlAction();
        
        $relayService = Mockery::mock(RelayCommandService::class);
        
        $relayService->shouldReceive('sendValveControl')
            ->once()
            ->with(Mockery::type(BatteryPack::class), 'open')
            ->andReturn([
                'success' => true,
                'command' => ['action' => 'open'],
                'response' => ['status' => 'opened'],
                'executed_at' => null
            ]);
        
        Log::shouldReceive('critical')->twice();
        Log::shouldReceive('channel')->with('audit')->andReturnSelf();
        Log::shouldReceive('info')->with('FIRE_SUPPRESSION_SUCCESS', Mockery::type('array'));
        
        $job = new TriggerFireSuppressionJob($controlAction);
        $job->handle($relayService);
        
        // Should handle null execution time gracefully
        $this->assertTrue(true); // Test passes if no exception thrown
    }
}