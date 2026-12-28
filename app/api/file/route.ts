import { gateway } from "@/lib/gateway";

export function GET(req: Request) {
  return gateway(req, "/file");
}
export const POST = GET;
export const DELETE = GET;
