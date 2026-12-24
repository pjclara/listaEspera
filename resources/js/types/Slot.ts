export interface Slot {
  id: number;
  team_id: number;
  sala: string;
  data: string;
  hora_inicio: string;
  hora_fim: string;
  tipo: "bloco_central" | "ambulatorio";
  localizacao: "HDA" | "CHL" | null;
  is_swapped: boolean;
  swapped_to_team_id: number | null;
  observacoes: string;
  repeat_type: "none" | "daily" | "weekly" | "biweekly" | "monthly";
  repeat_until: string | null;

}
