import { z } from "zod";
import { id, currency } from "./model";
const amount = z.number().int().positive().max(99999999999);
const shareAmount = z.number().int().nonnegative().max(99999999999);
function requireField(
  ctx: z.RefinementCtx,
  present: boolean,
  path: string,
  message = "required",
) {
  if (!present) ctx.addIssue({ code: "custom", path: [path], message });
}
export const groupCommand = z
  .object({
    op: z.enum([
      "create",
      "invite",
      "accept",
      "reject",
      "revoke",
      "remove",
      "share",
      "pay",
      "notify",
      "delete",
    ]),
    id: id.optional(),
    gid: id.optional(),
    member: id.optional(),
    token: z
      .string()
      .regex(/^[a-f0-9]{64}$/)
      .optional(),
    name: z.string().trim().min(1).max(100).optional(),
    share: id.optional(),
    sub: id.optional(),
    currency: currency.optional(),
    amount: amount.optional(),
    shares: z.record(id, shareAmount).optional(),
  })
  .superRefine((v, ctx) => {
    switch (v.op) {
      case "create":
        requireField(ctx, !!v.name, "name");
        break;
      case "invite":
      case "delete":
      case "revoke":
        requireField(ctx, !!v.gid, "gid");
        break;
      case "accept":
      case "reject":
        requireField(ctx, !!v.token, "token");
        break;
      case "remove":
      case "notify":
        requireField(ctx, !!v.gid, "gid");
        requireField(ctx, !!v.member, "member");
        break;
      case "share":
        requireField(ctx, !!v.gid, "gid");
        requireField(ctx, !!v.name, "name");
        requireField(ctx, !!v.currency, "currency");
        requireField(ctx, v.amount !== undefined, "amount");
        if (v.shares !== undefined) {
          const values = Object.values(v.shares);
          if (values.length === 0) {
            ctx.addIssue({
              code: "custom",
              path: ["shares"],
              message: "empty",
            });
          } else if (
            v.amount !== undefined &&
            values.reduce((a, b) => a + b, 0) !== v.amount
          ) {
            ctx.addIssue({ code: "custom", path: ["shares"], message: "sum" });
          }
        }
        break;
      case "pay":
        requireField(ctx, !!v.gid, "gid");
        requireField(ctx, !!v.share, "share");
        requireField(ctx, !!v.member, "member");
        requireField(ctx, v.amount !== undefined, "amount");
        break;
    }
  });
