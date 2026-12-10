// GET /api/mobile/v1/notices. Only counts and labels: no customer data.
export type NoticeLine = {
  key: string;
  label: string; // human sentence incl. the count, shown as is
  title: string; // short name without the count
  count: number;
  severity: string; // danger | warn | info | ok; unknown values are shown neutral
  hint: string;
  loans_query: Record<string, string | number> | null; // exact GET /loans filter; null = not a loan list
};

export type NoticesResponse = {
  lines: NoticeLine[];
  total: number;
  unseen: boolean;
  popup: boolean;
};
