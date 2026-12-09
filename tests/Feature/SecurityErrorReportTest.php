<?php

use App\Models\Building;
use App\Models\BuildingFloor;
use App\Models\Cctv;
use App\Models\User;

test('security role can report error for indoor cctv with automatic account name', function () {
    $securityUser = User::factory()->create([
        'name' => 'Budi Security',
        'role' => 'security',
    ]);

    $building = Building::create([
        'name' => 'Gedung Utama',
        'marker_lat' => -7.123,
        'marker_lng' => 112.123,
        'north' => -7.120,
        'south' => -7.126,
        'east' => 112.126,
        'west' => 112.120,
        'rotation_deg' => 0,
    ]);

    $floor = BuildingFloor::create([
        'building_id' => $building->id,
        'floor_number' => 1,
        'floor_name' => 'Lantai 1',
    ]);

    $cctv = Cctv::create([
        'is_outdoor' => false,
        'building_id' => $building->id,
        'building_floor_id' => $floor->id,
        'name' => 'CCTV Lobby',
        'cctv_type' => 'dome',
        'x_norm' => 0.5,
        'y_norm' => 0.5,
        'is_error' => false,
        'last_maintenance_at' => now(),
    ]);

    $response = $this->actingAs($securityUser)
        ->postJson(route('maintenance.cctvs.securityReportError', $cctv));

    $response->assertOk()
        ->assertJsonPath('cctv.is_error', true)
        ->assertJsonPath('cctv.error_description', 'Pelaporan error oleh security (Budi Security)')
        ->assertJsonPath('cctv.last_error_officer_name', 'Budi Security');

    $this->assertDatabaseHas('cctvs', [
        'id' => $cctv->id,
        'is_error' => true,
    ]);

    $this->assertDatabaseHas('cctv_error_logs', [
        'cctv_id' => $cctv->id,
        'user_id' => $securityUser->id,
        'technician_name' => 'Budi Security',
        'description' => 'Pelaporan error oleh security (Budi Security)',
    ]);
});

test('security role can report error for outdoor cctv with automatic account name', function () {
    $securityUser = User::factory()->create([
        'name' => 'Agus Pos Barat',
        'role' => 'security',
    ]);

    $outdoorCctv = Cctv::create([
        'is_outdoor' => true,
        'name' => 'CCTV Gerbang Barat',
        'cctv_type' => 'bullet',
        'lat' => -7.456,
        'lng' => 112.456,
        'is_error' => false,
        'last_maintenance_at' => now(),
    ]);

    $response = $this->actingAs($securityUser)
        ->postJson(route('outdoor.cctvs.securityReportError', $outdoorCctv));

    $response->assertOk()
        ->assertJsonPath('cctv.is_error', true)
        ->assertJsonPath('cctv.error_description', 'Pelaporan error oleh security (Agus Pos Barat)')
        ->assertJsonPath('cctv.last_error_officer', 'Agus Pos Barat');

    $this->assertDatabaseHas('cctvs', [
        'id' => $outdoorCctv->id,
        'is_error' => true,
    ]);

    $this->assertDatabaseHas('cctv_error_logs', [
        'cctv_id' => $outdoorCctv->id,
        'user_id' => $securityUser->id,
        'technician_name' => 'Agus Pos Barat',
        'description' => 'Pelaporan error oleh security (Agus Pos Barat)',
    ]);
});

test('error reported by security triggers active errors notification endpoint', function () {
    $securityUser = User::factory()->create([
        'name' => 'Siti Pos Timur',
        'role' => 'security',
    ]);

    $outdoorCctv = Cctv::create([
        'is_outdoor' => true,
        'name' => 'CCTV Gerbang Timur',
        'cctv_type' => 'bullet',
        'lat' => -7.789,
        'lng' => 112.789,
        'is_error' => false,
        'last_maintenance_at' => now(),
    ]);

    $this->actingAs($securityUser)
        ->postJson(route('outdoor.cctvs.securityReportError', $outdoorCctv))
        ->assertOk();

    $notifResponse = $this->actingAs($securityUser)
        ->getJson(route('api.active.errors'));

    $notifResponse->assertOk()
        ->assertJsonFragment([
            'id' => $outdoorCctv->id,
            'cctv_name' => 'CCTV Gerbang Timur',
            'is_outdoor' => true,
        ]);
});

test('total cctv error on dashboard and sse stream counts error reported by security', function () {
    $securityUser = User::factory()->create([
        'name' => 'Doni Security',
        'role' => 'security',
    ]);

    $building = Building::create([
        'name' => 'Gedung Terminal',
        'marker_lat' => -7.123,
        'marker_lng' => 112.123,
        'north' => -7.120,
        'south' => -7.126,
        'east' => 112.126,
        'west' => 112.120,
        'rotation_deg' => 0,
    ]);

    $floor = BuildingFloor::create([
        'building_id' => $building->id,
        'floor_number' => 1,
        'floor_name' => 'Lantai 1',
    ]);

    $indoorCctv = Cctv::create([
        'is_outdoor' => false,
        'building_id' => $building->id,
        'building_floor_id' => $floor->id,
        'name' => 'CCTV Ruang Tunggu',
        'cctv_type' => 'dome',
        'x_norm' => 0.5,
        'y_norm' => 0.5,
        'is_error' => false,
        'last_maintenance_at' => now(),
    ]);

    $outdoorCctv = Cctv::create([
        'is_outdoor' => true,
        'name' => 'CCTV Parkir',
        'cctv_type' => 'bullet',
        'lat' => -7.456,
        'lng' => 112.456,
        'is_error' => false,
        'last_maintenance_at' => now(),
    ]);

    // Report error for indoor
    $this->actingAs($securityUser)
        ->postJson(route('maintenance.cctvs.securityReportError', $indoorCctv))
        ->assertOk();

    // Report error for outdoor
    $this->actingAs($securityUser)
        ->postJson(route('outdoor.cctvs.securityReportError', $outdoorCctv))
        ->assertOk();

    // Check dashboard view variables
    $dashboardResponse = $this->actingAs($securityUser)->get(route('dashboard'));
    $dashboardResponse->assertOk()
        ->assertViewHas('totalErrorAll', 1)
        ->assertViewHas('totalOutdoorError', 1)
        ->assertViewHas('totalErrorGabungan', 2)
        ->assertViewHas('totalCctvAll', 1)
        ->assertViewHas('totalOutdoorAll', 1)
        ->assertViewHas('totalCctvGabungan', 2);

    // Check monitoring view variables
    $monitoringResponse = $this->actingAs($securityUser)->get(route('buildings.monitoring'));
    $monitoringResponse->assertOk()
        ->assertViewHas('totalErrorAll', 1)
        ->assertViewHas('totalOutdoorError', 1)
        ->assertViewHas('totalErrorGabungan', 2);

    // Check SSE stream endpoint
    $streamResponse = $this->actingAs($securityUser)->getJson(route('api.cctv.stream'));
    $streamResponse->assertOk()
        ->assertJsonPath('totalIndoorError', 1)
        ->assertJsonPath('totalOutdoorError', 1)
        ->assertJsonPath('totalErrorGabungan', 2);
});
