enum WorkspaceMode { mechanic, customerOrFleet, supervisor }

class BmsBranchRef {
  final int id;
  final String code;
  final String name;

  const BmsBranchRef({
    required this.id,
    required this.code,
    required this.name,
  });

  factory BmsBranchRef.fromJson(Map<String, dynamic> json) {
    return BmsBranchRef(
      id: (json['id'] as num?)?.toInt() ?? 0,
      code: json['branch_code']?.toString() ?? '',
      name: json['name']?.toString() ?? '-',
    );
  }

  Map<String, dynamic> toJson() => {
    'id': id,
    'branch_code': code,
    'name': name,
  };
}

class BmsUser {
  final int id;
  final String name;
  final String email;
  final int? defaultBranchId;
  final int? customerId;
  final int? fleetCompanyId;
  final List<String> roleSlugs;
  final List<String> permissions;
  final List<BmsBranchRef> branches;
  final String tenantName;

  const BmsUser({
    required this.id,
    required this.name,
    required this.email,
    this.defaultBranchId,
    this.customerId,
    this.fleetCompanyId,
    required this.roleSlugs,
    required this.permissions,
    required this.branches,
    this.tenantName = 'Bengkel SaaS',
  });

  WorkspaceMode get workspaceMode {
    if (roleSlugs.contains('mechanic') && !roleSlugs.contains('owner') && !roleSlugs.contains('manager')) {
      return WorkspaceMode.mechanic;
    }
    if (roleSlugs.contains('customer') || roleSlugs.contains('fleet_manager')) {
      return WorkspaceMode.customerOrFleet;
    }
    return WorkspaceMode.supervisor;
  }

  bool get isFleetPic => roleSlugs.contains('fleet_manager') || fleetCompanyId != null;

  factory BmsUser.fromAuthEnvelope(Map<String, dynamic> data) {
    final userJson = (data['user'] as Map<String, dynamic>?) ?? data;
    final tenantJson = data['tenant'] as Map<String, dynamic>?;
    final rawRoles = (userJson['roles'] as List<dynamic>?) ?? const [];
    final rawPerms = (userJson['permissions'] as List<dynamic>?) ?? const [];
    final rawBranches = (userJson['branches'] as List<dynamic>?) ?? const [];

    return BmsUser(
      id: (userJson['id'] as num?)?.toInt() ?? 0,
      name: userJson['name']?.toString() ?? 'Pengguna',
      email: userJson['email']?.toString() ?? '',
      defaultBranchId: (userJson['default_branch_id'] as num?)?.toInt(),
      customerId: (userJson['customer_id'] as num?)?.toInt(),
      fleetCompanyId: (userJson['fleet_company_id'] as num?)?.toInt(),
      roleSlugs: rawRoles
          .map((r) => r is Map<String, dynamic> ? r['slug']?.toString() ?? '' : r.toString())
          .where((s) => s.isNotEmpty)
          .toList(),
      permissions: rawPerms.map((p) => p.toString()).toList(),
      branches: rawBranches
          .whereType<Map<String, dynamic>>()
          .map(BmsBranchRef.fromJson)
          .toList(),
      tenantName: tenantJson?['name']?.toString() ?? userJson['tenant_name']?.toString() ?? 'Bengkel SaaS',
    );
  }

  Map<String, dynamic> toJson() => {
    'id': id,
    'name': name,
    'email': email,
    'default_branch_id': defaultBranchId,
    'customer_id': customerId,
    'fleet_company_id': fleetCompanyId,
    'roles': roleSlugs.map((s) => {'slug': s}).toList(),
    'permissions': permissions,
    'branches': branches.map((b) => b.toJson()).toList(),
    'tenant_name': tenantName,
  };
}

class MechanicTaskItem {
  final int assignmentId;
  final int workOrderId;
  final String woNumber;
  final String woStatus;
  final String assignmentRole;
  final String assignmentStatus;
  final String plateNumber;
  final String vehicleLabel;
  final String complaint;
  final int estimatedMinutes;
  final int actualDurationMinutes;
  final int reworkCount;
  final String? reworkNotes;

  const MechanicTaskItem({
    required this.assignmentId,
    required this.workOrderId,
    required this.woNumber,
    required this.woStatus,
    required this.assignmentRole,
    required this.assignmentStatus,
    required this.plateNumber,
    required this.vehicleLabel,
    required this.complaint,
    required this.estimatedMinutes,
    required this.actualDurationMinutes,
    this.reworkCount = 0,
    this.reworkNotes,
  });

  factory MechanicTaskItem.fromJson(Map<String, dynamic> json) {
    final wo = (json['work_order'] as Map<String, dynamic>?) ?? const {};
    final veh = (wo['vehicle'] as Map<String, dynamic>?) ?? const {};
    return MechanicTaskItem(
      assignmentId: (json['id'] as num?)?.toInt() ?? 0,
      workOrderId: (json['work_order_id'] as num?)?.toInt() ?? (wo['id'] as num?)?.toInt() ?? 0,
      woNumber: json['wo_number']?.toString() ?? wo['wo_number']?.toString() ?? 'WO-#${json['work_order_id']}',
      woStatus: json['wo_status']?.toString() ?? wo['status']?.toString() ?? 'in_progress',
      assignmentRole: json['assignment_role']?.toString() ?? 'lead',
      assignmentStatus: json['status']?.toString() ?? 'assigned',
      plateNumber: json['plate_number']?.toString() ?? veh['plate_number']?.toString() ?? '-',
      vehicleLabel: json['vehicle_label']?.toString() ?? '${veh['brand'] ?? ''} ${veh['model'] ?? ''}'.trim(),
      complaint: wo['complaint']?.toString() ?? '-',
      estimatedMinutes: (json['estimated_minutes'] as num?)?.toInt() ?? 0,
      actualDurationMinutes:
          (json['actual_minutes'] as num?)?.toInt() ??
          (json['actual_duration_minutes'] as num?)?.toInt() ??
          0,
      reworkCount: (json['rework_count'] as num?)?.toInt() ?? 0,
      reworkNotes: json['rework_notes']?.toString(),
    );
  }
}

class RequestedFindingItem {
  final String itemType;
  final String itemName;
  final double qty;
  final double unitPrice;

  const RequestedFindingItem({
    required this.itemType,
    required this.itemName,
    required this.qty,
    required this.unitPrice,
  });

  Map<String, dynamic> toJson() => {
    'item_type': itemType,
    'item_name': itemName,
    'qty': qty,
    'unit_price': unitPrice,
  };

  factory RequestedFindingItem.fromJson(Map<String, dynamic> json) {
    return RequestedFindingItem(
      itemType: json['item_type']?.toString() ?? 'sparepart',
      itemName: json['item_name']?.toString() ?? '',
      qty: (json['qty'] as num?)?.toDouble() ?? 1,
      unitPrice: (json['unit_price'] as num?)?.toDouble() ?? 0,
    );
  }
}

class OfflineMechanicDraft {
  static const Set<String> allowedOfflineLogTypes = {
    'start',
    'pause',
    'resume',
    'complete',
    'progress_note',
    'checklist',
    'additional_finding',
    'part_request',
  };

  final String clientDraftUuid;
  final int workOrderId;
  final String woNumber;
  final int? mechanicAssignmentId;
  final int? workOrderItemId;
  final String logType;
  final int? durationMinutes;
  final String? notes;
  final List<Map<String, dynamic>>? checklistPayload;
  final List<RequestedFindingItem>? requestedItemsPayload;
  final String? localPhotoPath;
  final String createdAtIso;
  final String syncStatus; // pending | synced | failed
  final String? lastError;

  const OfflineMechanicDraft({
    required this.clientDraftUuid,
    required this.workOrderId,
    required this.woNumber,
    this.mechanicAssignmentId,
    this.workOrderItemId,
    required this.logType,
    this.durationMinutes,
    this.notes,
    this.checklistPayload,
    this.requestedItemsPayload,
    this.localPhotoPath,
    required this.createdAtIso,
    this.syncStatus = 'pending',
    this.lastError,
  });

  OfflineMechanicDraft copyWith({
    String? syncStatus,
    String? lastError,
  }) {
    return OfflineMechanicDraft(
      clientDraftUuid: clientDraftUuid,
      workOrderId: workOrderId,
      woNumber: woNumber,
      mechanicAssignmentId: mechanicAssignmentId,
      workOrderItemId: workOrderItemId,
      logType: logType,
      durationMinutes: durationMinutes,
      notes: notes,
      checklistPayload: checklistPayload,
      requestedItemsPayload: requestedItemsPayload,
      localPhotoPath: localPhotoPath,
      createdAtIso: createdAtIso,
      syncStatus: syncStatus ?? this.syncStatus,
      lastError: lastError,
    );
  }

  Map<String, dynamic> toApiSyncPayload() => {
    'work_order_id': workOrderId,
    if (mechanicAssignmentId != null) 'mechanic_assignment_id': mechanicAssignmentId,
    if (workOrderItemId != null) 'work_order_item_id': workOrderItemId,
    'client_draft_uuid': clientDraftUuid,
    'log_type': logType,
    'logged_at': createdAtIso,
    if (durationMinutes != null) 'duration_minutes': durationMinutes,
    if (notes != null && notes!.isNotEmpty) 'notes': notes,
    if (checklistPayload != null) 'checklist_payload': checklistPayload,
    if (requestedItemsPayload != null)
      'requested_items_payload': requestedItemsPayload!.map((e) => e.toJson()).toList(),
  };

  Map<String, dynamic> toStorageJson() => {
    ...toApiSyncPayload(),
    'wo_number': woNumber,
    'local_photo_path': localPhotoPath,
    'sync_status': syncStatus,
    'last_error': lastError,
  };

  factory OfflineMechanicDraft.fromStorageJson(Map<String, dynamic> json) {
    final rawChecklist = json['checklist_payload'] as List<dynamic>?;
    final rawReq = json['requested_items_payload'] as List<dynamic>?;
    return OfflineMechanicDraft(
      clientDraftUuid: json['client_draft_uuid']?.toString() ?? '',
      workOrderId: (json['work_order_id'] as num?)?.toInt() ?? 0,
      woNumber: json['wo_number']?.toString() ?? 'WO',
      mechanicAssignmentId: (json['mechanic_assignment_id'] as num?)?.toInt(),
      workOrderItemId: (json['work_order_item_id'] as num?)?.toInt(),
      logType: json['log_type']?.toString() ?? 'progress_note',
      durationMinutes: (json['duration_minutes'] as num?)?.toInt(),
      notes: json['notes']?.toString(),
      checklistPayload: rawChecklist?.whereType<Map<String, dynamic>>().toList(),
      requestedItemsPayload: rawReq
          ?.whereType<Map<String, dynamic>>()
          .map(RequestedFindingItem.fromJson)
          .toList(),
      localPhotoPath: json['local_photo_path']?.toString(),
      createdAtIso: json['logged_at']?.toString() ?? DateTime.now().toIso8601String(),
      syncStatus: json['sync_status']?.toString() ?? 'pending',
      lastError: json['last_error']?.toString(),
    );
  }
}

class EstimateVersionSummary {
  final int versionId;
  final String estimateNumber;
  final String versionCode;
  final String status;
  final double grandTotal;
  final String woNumber;
  final String plateNumber;
  final int tierApprovalsCount;
  final String? latestTierLabel;

  const EstimateVersionSummary({
    required this.versionId,
    required this.estimateNumber,
    required this.versionCode,
    required this.status,
    required this.grandTotal,
    required this.woNumber,
    required this.plateNumber,
    this.tierApprovalsCount = 0,
    this.latestTierLabel,
  });

  factory EstimateVersionSummary.fromEstimateJson(Map<String, dynamic> json) {
    final versions = (json['versions'] as List<dynamic>?) ?? const [];
    final currentId = (json['current_version_id'] as num?)?.toInt();
    Map<String, dynamic> ver = const {};
    for (final v in versions) {
      if (v is Map<String, dynamic>) {
        if (currentId != null && (v['id'] as num?)?.toInt() == currentId) {
          ver = v;
          break;
        }
        ver = v;
      }
    }
    final tierApprovals = (ver['tier_approvals'] as List<dynamic>?) ?? const [];
    String? latestTier;
    if (tierApprovals.isNotEmpty && tierApprovals.last is Map<String, dynamic>) {
      final lastMap = tierApprovals.last as Map<String, dynamic>;
      latestTier = 'Tahap ${lastMap['tier_level']}: ${lastMap['tier_name'] ?? ''} (${lastMap['decision']})';
    }
    final wo = (json['work_order'] as Map<String, dynamic>?) ?? const {};
    final veh = (json['vehicle'] as Map<String, dynamic>?) ?? const {};
    return EstimateVersionSummary(
      versionId: (ver['id'] as num?)?.toInt() ?? currentId ?? 0,
      estimateNumber: json['estimate_number']?.toString() ?? '-',
      versionCode: ver['version_code']?.toString() ?? 'V1',
      status: ver['status']?.toString() ?? json['status']?.toString() ?? 'draft',
      grandTotal: double.tryParse(ver['grand_total']?.toString() ?? '0') ?? 0,
      woNumber: wo['wo_number']?.toString() ?? '-',
      plateNumber: veh['plate_number']?.toString() ?? '-',
      tierApprovalsCount: tierApprovals.length,
      latestTierLabel: latestTier,
    );
  }
}
