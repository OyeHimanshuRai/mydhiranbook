// Shapes of the staff and roles endpoints (data of the MobileApi envelope).
export type StaffRole = { id: number; name: string; display_name: string };
export type StaffRow = {
  id: number; name: string | null; mobile_masked: string | null; email_masked: string | null; role: StaffRole | null;
  active: boolean; removed: boolean; removed_on: string | null; joined: string | null; last_seen_at: string | null;
  is_self: boolean; is_owner: boolean; can_manage: boolean;
};
export type StaffList = { staff: StaffRow[]; roles: StaffRole[]; limit: number | null; count: number; can_add: boolean; can_manage: boolean };
export type StaffPerson = { id: number; name: string | null; mobile_number: string | null; email: string | null; role: StaffRole | null };
export type StaffDetail = { staff: StaffPerson; roles: StaffRole[] };

export type RoleRow = { id: number; name: string; display_name: string; is_owner: boolean; is_mine: boolean; editable: boolean; permission_ids: number[] };
export type PermItem = { id: number; name: string; label: string; grantable: boolean };
export type PermGroup = { group: string; label: string; items: PermItem[] };
export type RolesData = { roles: RoleRow[]; permissions: PermGroup[]; total: number };
