export interface Ability {
  id: number
  name: string
  title: string | null
  entity_id: number | null
  entity_type: string | null
  only_owned: boolean
  scope: number | null
  created_at: string
  updated_at: string
}

export interface RoleSettingsMenu {
  company_info: boolean
  preferences: boolean
  exchange_rate: boolean
  tax_types: boolean
  sms_manager: boolean
}

/** A role the super administrator defines for every company. */
export interface RolePreset {
  id: number
  key: string
  title: string
  /** The Owner preset: every ability, cannot be removed. */
  is_owner: boolean
  role_name: string
  abilities: string[]
  settings_menu: RoleSettingsMenu
}

export interface Role {
  id: number
  name: string
  title: string | null
  level: number | null
  /** The role preset this is a company's copy of (`owner` included), or null. */
  preset?: string | null
  /** The company the role belongs to (present on a user's roles). */
  scope?: number | null
  formatted_created_at: string
  abilities: Ability[]
}
