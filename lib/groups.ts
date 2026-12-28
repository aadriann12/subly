import { z } from "zod";
import { id, currency } from "./model";
const amount = z.number().int().positive().max(99999999999);
export const groupCommand = z.object({
  op: z.enum([
    "create",
    "invite",
    "accept",
    "reject",
    "remove",
    "share",
    "pay",
    "notify",
    "delete",
  ]),
  gid: id.optional(),
  member: id.optional(),
  token: z.string().length(64).optional(),
  name: z.string().trim().min(1).max(100).optional(),
  share: id.optional(),
  currency: currency.optional(),
  amount: amount.optional(),
  shares: z.record(id, amount).optional(),
});
