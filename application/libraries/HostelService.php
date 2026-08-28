<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Hostel Management — master data orchestration (Hostel, Building, Floor,
 * Room, Bed): validation, branch-ownership checks, parent/child hierarchy
 * checks, and capacity enforcement. Trivial CRUD is delegated to
 * CommonModel; domain-specific queries live in the dedicated
 * Hostel*Model classes. Mirrors AssetService's structure so the two
 * modules stay consistent, but the two are otherwise fully independent -
 * no Asset class is referenced here and no Asset table is touched.
 */
final class HostelService
{
    private const ROOM_TYPES = ['single', 'double', 'triple', 'four_bed', 'dormitory'];
    private const ROOM_STATUSES = ['active', 'inactive', 'maintenance'];
    private const BED_STATUSES = ['available', 'occupied', 'reserved', 'maintenance', 'blocked'];
    private const GENDERS = ['male', 'female', 'co_ed', 'other'];

    private CI_Controller $ci;

    public function __construct()
    {
        $this->ci = get_instance();
        $this->ci->load->model('CommonModel');
        $this->ci->load->model('HostelModel');
        $this->ci->load->model('HostelBuildingModel');
        $this->ci->load->model('HostelFloorModel');
        $this->ci->load->model('HostelRoomModel');
        $this->ci->load->model('HostelBedModel');
    }

    // ----------------------------------------------------------------
    // Hostel
    // ----------------------------------------------------------------

    public function createHostel(int $branchID, int $userID, array $params): array
    {
        $name = trim((string) ($params['name'] ?? ''));
        if ($name === '') {
            return $this->fail(REQUIRED_FIELD);
        }
        if ($this->ci->HostelModel->nameExists($branchID, $name)) {
            return $this->fail('Hostel already exists');
        }
        $gender = (string) ($params['gender'] ?? 'co_ed');
        if (!in_array($gender, self::GENDERS, true)) {
            return $this->fail(REQUIRED_FIELD);
        }

        $insert = [
            'fk_branchID' => $branchID,
            'name' => $name,
            'code' => trim((string) ($params['code'] ?? '')) ?: null,
            'hostel_type' => trim((string) ($params['hostel_type'] ?? '')) ?: null,
            'gender' => $gender,
            'capacity' => (int) ($params['capacity'] ?? 0) ?: null,
            'warden_staff_id' => (int) ($params['warden_staff_id'] ?? 0) ?: null,
            'address' => trim((string) ($params['address'] ?? '')) ?: null,
            'description' => trim((string) ($params['description'] ?? '')) ?: null,
            'status' => 'active',
            'created_by' => $userID,
        ];

        $id = $this->ci->CommonModel->data_insert('hostels', $insert);
        if (!$id) {
            return $this->fail(PLEASE_TRY_AGAIN, 500);
        }
        $insert['id'] = $id;
        return $this->ok('Hostel added successfully', $insert);
    }

    public function updateHostel(int $branchID, int $hostelID, array $params): array
    {
        $existingRows = $this->ci->CommonModel->showalldata('hostels', $hostelID, $branchID);
        if (!$existingRows) {
            return $this->fail(NO_DATA_FOUND, 404);
        }
        $existing = $existingRows[0];

        $name = trim((string) ($params['name'] ?? $existing['name']));
        if ($name === '') {
            return $this->fail(REQUIRED_FIELD);
        }
        if ($this->ci->HostelModel->nameExists($branchID, $name, $hostelID)) {
            return $this->fail('Hostel already exists');
        }
        $gender = (string) ($params['gender'] ?? $existing['gender']);
        if (!in_array($gender, self::GENDERS, true)) {
            return $this->fail(REQUIRED_FIELD);
        }

        $update = [
            'name' => $name,
            'code' => trim((string) ($params['code'] ?? $existing['code'] ?? '')) ?: null,
            'hostel_type' => trim((string) ($params['hostel_type'] ?? $existing['hostel_type'] ?? '')) ?: null,
            'gender' => $gender,
            'capacity' => array_key_exists('capacity', $params) ? ((int) $params['capacity'] ?: null) : $existing['capacity'],
            'warden_staff_id' => array_key_exists('warden_staff_id', $params) ? ((int) $params['warden_staff_id'] ?: null) : $existing['warden_staff_id'],
            'address' => trim((string) ($params['address'] ?? $existing['address'] ?? '')) ?: null,
            'description' => trim((string) ($params['description'] ?? $existing['description'] ?? '')) ?: null,
        ];

        $this->ci->CommonModel->data_update('hostels', $update, ['id' => $hostelID]);
        $update['id'] = $hostelID;
        return $this->ok('Hostel updated successfully', $update);
    }

    public function toggleHostelStatus(int $branchID, int $hostelID, string $status): array
    {
        if (!in_array($status, ['active', 'inactive'], true)) {
            return $this->fail(REQUIRED_FIELD);
        }
        if (!$this->ci->CommonModel->showalldata('hostels', $hostelID, $branchID)) {
            return $this->fail(NO_DATA_FOUND, 404);
        }
        $this->ci->CommonModel->data_update('hostels', ['status' => $status], ['id' => $hostelID]);
        return $this->ok('Hostel status updated successfully', ['id' => $hostelID, 'status' => $status]);
    }

    public function deleteHostel(int $branchID, int $hostelID): array
    {
        if (!$this->ci->CommonModel->showalldata('hostels', $hostelID, $branchID)) {
            return $this->fail(NO_DATA_FOUND, 404);
        }
        if ($this->ci->HostelModel->hasBuildings($branchID, $hostelID)) {
            return $this->fail('Hostel has buildings and cannot be deleted');
        }
        $this->ci->CommonModel->data_remove('hostels', ['id' => $hostelID]);
        return $this->ok(DELETE_SUCCESSFULL, []);
    }

    // ----------------------------------------------------------------
    // Building
    // ----------------------------------------------------------------

    public function createBuilding(int $branchID, int $userID, array $params): array
    {
        $hostelID = (int) ($params['hostel_id'] ?? 0);
        $name = trim((string) ($params['name'] ?? ''));
        if ($hostelID <= 0 || $name === '') {
            return $this->fail(REQUIRED_FIELD);
        }
        if (!$this->ci->CommonModel->showalldata('hostels', $hostelID, $branchID)) {
            return $this->fail('Invalid hostel');
        }
        if ($this->ci->HostelBuildingModel->nameExists($branchID, $hostelID, $name)) {
            return $this->fail('Building already exists in this hostel');
        }

        $insert = [
            'fk_branchID' => $branchID,
            'hostel_id' => $hostelID,
            'name' => $name,
            'code' => trim((string) ($params['code'] ?? '')) ?: null,
            'number_of_floors' => (int) ($params['number_of_floors'] ?? 0),
            'capacity' => (int) ($params['capacity'] ?? 0) ?: null,
            'warden_staff_id' => (int) ($params['warden_staff_id'] ?? 0) ?: null,
            'status' => 'active',
            'created_by' => $userID,
        ];

        $id = $this->ci->CommonModel->data_insert('hostel_buildings', $insert);
        if (!$id) {
            return $this->fail(PLEASE_TRY_AGAIN, 500);
        }
        $insert['id'] = $id;
        return $this->ok('Building added successfully', $insert);
    }

    public function updateBuilding(int $branchID, int $buildingID, array $params): array
    {
        $existingRows = $this->ci->CommonModel->showalldata('hostel_buildings', $buildingID, $branchID);
        if (!$existingRows) {
            return $this->fail(NO_DATA_FOUND, 404);
        }
        $existing = $existingRows[0];

        $name = trim((string) ($params['name'] ?? $existing['name']));
        if ($name === '') {
            return $this->fail(REQUIRED_FIELD);
        }
        if ($this->ci->HostelBuildingModel->nameExists($branchID, (int) $existing['hostel_id'], $name, $buildingID)) {
            return $this->fail('Building already exists in this hostel');
        }

        $update = [
            'name' => $name,
            'code' => trim((string) ($params['code'] ?? $existing['code'] ?? '')) ?: null,
            'number_of_floors' => array_key_exists('number_of_floors', $params) ? (int) $params['number_of_floors'] : $existing['number_of_floors'],
            'capacity' => array_key_exists('capacity', $params) ? ((int) $params['capacity'] ?: null) : $existing['capacity'],
            'warden_staff_id' => array_key_exists('warden_staff_id', $params) ? ((int) $params['warden_staff_id'] ?: null) : $existing['warden_staff_id'],
        ];

        $this->ci->CommonModel->data_update('hostel_buildings', $update, ['id' => $buildingID]);
        $update['id'] = $buildingID;
        return $this->ok('Building updated successfully', $update);
    }

    public function toggleBuildingStatus(int $branchID, int $buildingID, string $status): array
    {
        if (!in_array($status, ['active', 'inactive'], true)) {
            return $this->fail(REQUIRED_FIELD);
        }
        if (!$this->ci->CommonModel->showalldata('hostel_buildings', $buildingID, $branchID)) {
            return $this->fail(NO_DATA_FOUND, 404);
        }
        $this->ci->CommonModel->data_update('hostel_buildings', ['status' => $status], ['id' => $buildingID]);
        return $this->ok('Building status updated successfully', ['id' => $buildingID, 'status' => $status]);
    }

    public function deleteBuilding(int $branchID, int $buildingID): array
    {
        if (!$this->ci->CommonModel->showalldata('hostel_buildings', $buildingID, $branchID)) {
            return $this->fail(NO_DATA_FOUND, 404);
        }
        if ($this->ci->HostelBuildingModel->hasFloors($branchID, $buildingID)) {
            return $this->fail('Building has floors and cannot be deleted');
        }
        $this->ci->CommonModel->data_remove('hostel_buildings', ['id' => $buildingID]);
        return $this->ok(DELETE_SUCCESSFULL, []);
    }

    // ----------------------------------------------------------------
    // Floor
    // ----------------------------------------------------------------

    public function createFloor(int $branchID, int $userID, array $params): array
    {
        $buildingID = (int) ($params['building_id'] ?? 0);
        $name = trim((string) ($params['name'] ?? ''));
        if ($buildingID <= 0 || $name === '') {
            return $this->fail(REQUIRED_FIELD);
        }
        $buildingRows = $this->ci->CommonModel->showalldata('hostel_buildings', $buildingID, $branchID);
        if (!$buildingRows) {
            return $this->fail('Invalid building');
        }
        if ($this->ci->HostelFloorModel->nameExists($branchID, $buildingID, $name)) {
            return $this->fail('Floor already exists in this building');
        }

        $insert = [
            'fk_branchID' => $branchID,
            'hostel_id' => (int) $buildingRows[0]['hostel_id'],
            'building_id' => $buildingID,
            'name' => $name,
            'floor_number' => (int) ($params['floor_number'] ?? 0),
            'status' => 'active',
            'created_by' => $userID,
        ];

        $id = $this->ci->CommonModel->data_insert('hostel_floors', $insert);
        if (!$id) {
            return $this->fail(PLEASE_TRY_AGAIN, 500);
        }
        $insert['id'] = $id;
        return $this->ok('Floor added successfully', $insert);
    }

    public function updateFloor(int $branchID, int $floorID, array $params): array
    {
        $existingRows = $this->ci->CommonModel->showalldata('hostel_floors', $floorID, $branchID);
        if (!$existingRows) {
            return $this->fail(NO_DATA_FOUND, 404);
        }
        $existing = $existingRows[0];

        $name = trim((string) ($params['name'] ?? $existing['name']));
        if ($name === '') {
            return $this->fail(REQUIRED_FIELD);
        }
        if ($this->ci->HostelFloorModel->nameExists($branchID, (int) $existing['building_id'], $name, $floorID)) {
            return $this->fail('Floor already exists in this building');
        }

        $update = [
            'name' => $name,
            'floor_number' => array_key_exists('floor_number', $params) ? (int) $params['floor_number'] : $existing['floor_number'],
        ];

        $this->ci->CommonModel->data_update('hostel_floors', $update, ['id' => $floorID]);
        $update['id'] = $floorID;
        return $this->ok('Floor updated successfully', $update);
    }

    public function toggleFloorStatus(int $branchID, int $floorID, string $status): array
    {
        if (!in_array($status, ['active', 'inactive'], true)) {
            return $this->fail(REQUIRED_FIELD);
        }
        if (!$this->ci->CommonModel->showalldata('hostel_floors', $floorID, $branchID)) {
            return $this->fail(NO_DATA_FOUND, 404);
        }
        $this->ci->CommonModel->data_update('hostel_floors', ['status' => $status], ['id' => $floorID]);
        return $this->ok('Floor status updated successfully', ['id' => $floorID, 'status' => $status]);
    }

    public function deleteFloor(int $branchID, int $floorID): array
    {
        if (!$this->ci->CommonModel->showalldata('hostel_floors', $floorID, $branchID)) {
            return $this->fail(NO_DATA_FOUND, 404);
        }
        if ($this->ci->HostelFloorModel->hasRooms($branchID, $floorID)) {
            return $this->fail('Floor has rooms and cannot be deleted');
        }
        $this->ci->CommonModel->data_remove('hostel_floors', ['id' => $floorID]);
        return $this->ok(DELETE_SUCCESSFULL, []);
    }

    // ----------------------------------------------------------------
    // Room
    // ----------------------------------------------------------------

    public function createRoom(int $branchID, int $userID, array $params): array
    {
        $floorID = (int) ($params['floor_id'] ?? 0);
        $roomNumber = trim((string) ($params['room_number'] ?? ''));
        $capacity = (int) ($params['capacity'] ?? 1);
        $roomType = (string) ($params['room_type'] ?? 'double');

        if ($floorID <= 0 || $roomNumber === '' || $capacity < 1) {
            return $this->fail(REQUIRED_FIELD);
        }
        if (!in_array($roomType, self::ROOM_TYPES, true)) {
            return $this->fail(REQUIRED_FIELD);
        }
        $floorRows = $this->ci->CommonModel->showalldata('hostel_floors', $floorID, $branchID);
        if (!$floorRows) {
            return $this->fail('Invalid floor');
        }
        $floor = $floorRows[0];
        if ($this->ci->HostelRoomModel->roomNumberExists($branchID, (int) $floor['building_id'], $roomNumber)) {
            return $this->fail('Room number already exists in this building');
        }

        $insert = [
            'fk_branchID' => $branchID,
            'hostel_id' => (int) $floor['hostel_id'],
            'building_id' => (int) $floor['building_id'],
            'floor_id' => $floorID,
            'room_number' => $roomNumber,
            'room_type' => $roomType,
            'capacity' => $capacity,
            'occupancy' => 0,
            'status' => 'active',
            'created_by' => $userID,
        ];

        $id = $this->ci->CommonModel->data_insert('hostel_rooms', $insert);
        if (!$id) {
            return $this->fail(PLEASE_TRY_AGAIN, 500);
        }
        $insert['id'] = $id;
        return $this->ok('Room added successfully', $insert);
    }

    public function updateRoom(int $branchID, int $roomID, array $params): array
    {
        $existingRows = $this->ci->CommonModel->showalldata('hostel_rooms', $roomID, $branchID);
        if (!$existingRows) {
            return $this->fail(NO_DATA_FOUND, 404);
        }
        $existing = $existingRows[0];

        $roomNumber = trim((string) ($params['room_number'] ?? $existing['room_number']));
        if ($roomNumber === '') {
            return $this->fail(REQUIRED_FIELD);
        }
        if ($this->ci->HostelRoomModel->roomNumberExists($branchID, (int) $existing['building_id'], $roomNumber, $roomID)) {
            return $this->fail('Room number already exists in this building');
        }

        $roomType = (string) ($params['room_type'] ?? $existing['room_type']);
        if (!in_array($roomType, self::ROOM_TYPES, true)) {
            return $this->fail(REQUIRED_FIELD);
        }

        $capacity = array_key_exists('capacity', $params) ? (int) $params['capacity'] : (int) $existing['capacity'];
        if ($capacity < (int) $existing['occupancy']) {
            return $this->fail('Capacity cannot be lower than current occupancy (' . $existing['occupancy'] . ')');
        }

        $update = [
            'room_number' => $roomNumber,
            'room_type' => $roomType,
            'capacity' => $capacity,
        ];

        $this->ci->CommonModel->data_update('hostel_rooms', $update, ['id' => $roomID]);
        $update['id'] = $roomID;
        return $this->ok('Room updated successfully', $update);
    }

    public function toggleRoomStatus(int $branchID, int $roomID, string $status): array
    {
        if (!in_array($status, self::ROOM_STATUSES, true)) {
            return $this->fail(REQUIRED_FIELD);
        }
        if (!$this->ci->CommonModel->showalldata('hostel_rooms', $roomID, $branchID)) {
            return $this->fail(NO_DATA_FOUND, 404);
        }
        $this->ci->CommonModel->data_update('hostel_rooms', ['status' => $status], ['id' => $roomID]);
        return $this->ok('Room status updated successfully', ['id' => $roomID, 'status' => $status]);
    }

    public function deleteRoom(int $branchID, int $roomID): array
    {
        if (!$this->ci->CommonModel->showalldata('hostel_rooms', $roomID, $branchID)) {
            return $this->fail(NO_DATA_FOUND, 404);
        }
        if ($this->ci->HostelRoomModel->hasBeds($branchID, $roomID)) {
            return $this->fail('Room has beds and cannot be deleted');
        }
        $this->ci->CommonModel->data_remove('hostel_rooms', ['id' => $roomID]);
        return $this->ok(DELETE_SUCCESSFULL, []);
    }

    // ----------------------------------------------------------------
    // Bed
    // ----------------------------------------------------------------

    public function createBed(int $branchID, int $userID, array $params): array
    {
        $roomID = (int) ($params['room_id'] ?? 0);
        $bedNumber = trim((string) ($params['bed_number'] ?? ''));
        if ($roomID <= 0 || $bedNumber === '') {
            return $this->fail(REQUIRED_FIELD);
        }
        $roomRows = $this->ci->CommonModel->showalldata('hostel_rooms', $roomID, $branchID);
        if (!$roomRows) {
            return $this->fail('Invalid room');
        }
        $room = $roomRows[0];
        if ($this->ci->HostelBedModel->bedNumberExists($branchID, $roomID, $bedNumber)) {
            return $this->fail('Bed number already exists in this room');
        }
        $existingBedCount = $this->ci->HostelBedModel->countBedsForRoom($branchID, $roomID);
        if ($existingBedCount >= (int) $room['capacity']) {
            return $this->fail('Room capacity (' . $room['capacity'] . ') reached; cannot add more beds');
        }

        $insert = [
            'fk_branchID' => $branchID,
            'hostel_id' => (int) $room['hostel_id'],
            'building_id' => (int) $room['building_id'],
            'floor_id' => (int) $room['floor_id'],
            'room_id' => $roomID,
            'bed_number' => $bedNumber,
            'status' => 'available',
            'created_by' => $userID,
        ];

        $id = $this->ci->CommonModel->data_insert('hostel_beds', $insert);
        if (!$id) {
            return $this->fail(PLEASE_TRY_AGAIN, 500);
        }
        $insert['id'] = $id;
        return $this->ok('Bed added successfully', $insert);
    }

    public function updateBedStatus(int $branchID, int $bedID, string $status): array
    {
        if (!in_array($status, self::BED_STATUSES, true)) {
            return $this->fail(REQUIRED_FIELD);
        }
        $rows = $this->ci->CommonModel->showalldata('hostel_beds', $bedID, $branchID);
        if (!$rows) {
            return $this->fail(NO_DATA_FOUND, 404);
        }
        $current = $rows[0]['status'];
        if (in_array($current, ['occupied', 'reserved'], true) && in_array($status, ['maintenance', 'blocked'], true)) {
            return $this->fail("Bed is currently '{$current}'; vacate it before changing to '{$status}'");
        }
        if ($current === 'occupied' && $status === 'available') {
            return $this->fail('Bed is occupied; use hostel exit/transfer to free it');
        }

        $this->ci->CommonModel->data_update('hostel_beds', ['status' => $status], ['id' => $bedID]);
        return $this->ok('Bed status updated successfully', ['id' => $bedID, 'status' => $status]);
    }

    public function deleteBed(int $branchID, int $bedID): array
    {
        $rows = $this->ci->CommonModel->showalldata('hostel_beds', $bedID, $branchID);
        if (!$rows) {
            return $this->fail(NO_DATA_FOUND, 404);
        }
        if (in_array($rows[0]['status'], ['occupied', 'reserved'], true)) {
            return $this->fail('Bed is in use and cannot be deleted');
        }
        $this->ci->CommonModel->data_remove('hostel_beds', ['id' => $bedID]);
        return $this->ok(DELETE_SUCCESSFULL, []);
    }

    private function ok(string $message, $data, int $code = 200): array
    {
        return ['success' => true, 'code' => $code, 'message' => $message, 'data' => $data];
    }

    private function fail(string $message, int $code = 400): array
    {
        return ['success' => false, 'code' => $code, 'message' => $message, 'data' => []];
    }
}
