import { gateway } from "@/lib/gateway";

export function GET(req: Request) {
  return gateway(req, "/fx");
}
