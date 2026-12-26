export type Access = {
  plan: string;
  plans: { id: string; limits: Record<string, number> }[];
  feature_flags: { name: string; enabled: boolean }[];
};
export function allowed(b: Access, feature: string, count = 0) {
  const limit = b.plans.find((x) => x.id === b.plan)?.limits[feature];
  return (
    !b.feature_flags.some((x) => x.name === feature && !x.enabled) &&
    (limit === undefined || count < limit)
  );
}
