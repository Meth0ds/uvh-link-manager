import { expect, test } from "@playwright/test";

test("production images serve app and public SPA routes through Caddy and Nginx", async ({ page }) => {
  const runtimeErrors: string[] = [];
  page.on("pageerror", (error) => runtimeErrors.push(error.message));
  const appResponse = await page.goto("https://app.uvh.localhost:8443/auth");
  expect(appResponse?.status()).toBe(200);
  await expect(page.getByRole("heading", { name: "Iniciar sesión en UVH", exact: true })).toBeVisible();

  // An empty app-root can exist even when the JS bundle fails to bootstrap.
  // Route-specific content proves that Angular actually rendered each page.
  const routes = [
    ["/help", "Centro de ayuda"],
    ["/status", "Estado del servicio"],
    ["/legal/terminos", "Términos del servicio"],
    ["/legal/privacidad", "Política de privacidad"],
  ] as const;
  for (const [path, heading] of routes) {
    const response = await page.goto(`https://uvh.localhost:8443${path}`);
    expect(response?.status(), `direct navigation to ${path}`).toBe(200);
    await expect(page.getByRole("heading", { name: heading, exact: true })).toBeVisible();
  }
  expect(runtimeErrors).toEqual([]);
});

test("release proxy emits the browser security policy and reaches PHP-FPM", async ({ request }) => {
  const page = await request.get("https://app.uvh.localhost:8443/auth");
  expect(page.status()).toBe(200);
  expect(page.headers()["strict-transport-security"]).toContain("max-age=");
  expect(page.headers()["content-security-policy"]).toContain("default-src 'self'");
  expect(page.headers()["x-content-type-options"]).toBe("nosniff");

  const health = await request.get("https://app.uvh.localhost:8443/health");
  expect(health.status()).toBe(200);
  expect(await health.json()).toMatchObject({ ok: true, service: "uvh-api" });
});

test("the sandboxed captcha frame can load its own script on both hosts", async ({ page }) => {
  // The vendor SDK is external and not needed to prove that our two files load.
  await page.route("https://js.hcaptcha.com/**", (route) => route.abort());
  for (const url of ["https://app.uvh.localhost:8443/auth", "https://uvh.localhost:8443/help"]) {
    await page.goto(url);
    await page.evaluate(() => {
      const frame = document.createElement("iframe");
      frame.id = "captcha-probe";
      // Same sandbox as the widget: without allow-same-origin the origin is opaque.
      frame.setAttribute("sandbox", "allow-scripts allow-forms allow-popups");
      frame.src = "/hcaptcha-frame.html";
      document.body.appendChild(frame);
    });
    const frame = await (await page.waitForSelector("#captcha-probe", { state: "attached" })).contentFrame();
    await frame!.waitForLoadState("load");
    await expect
      .poll(() => frame!.evaluate(() => typeof (window as unknown as Record<string, unknown>)["uvhHcaptchaSdkReady"]), { message: url })
      .toBe("function");
  }
});
