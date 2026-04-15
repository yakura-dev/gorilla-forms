/**
 * Frontend analytics tracker for Yakura Gorilla Forms.
 * Tracks impressions, field interactions, page views, and submissions.
 */

export class AnalyticsTracker {
  private formId: number;
  private restUrl: string;
  private sessionId: string;
  private events: Array<Record<string, unknown>> = [];
  private fieldTimers: Map<string, number> = new Map();
  private startTime = Date.now();
  private flushing = false;

  constructor(formId: number, restUrl: string) {
    this.formId = formId;
    this.restUrl = restUrl;
    this.sessionId = crypto.randomUUID?.() ?? Math.random().toString(36).slice(2);

    // Flush on page unload
    window.addEventListener('beforeunload', () => this.flush(true));

    // Periodic flush every 30s
    setInterval(() => this.flush(), 30000);
  }

  trackImpression(): void {
    this.addEvent('impression');
  }

  trackStart(): void {
    this.addEvent('start');
  }

  trackFieldFocus(fieldId: string): void {
    this.fieldTimers.set(fieldId, Date.now());
  }

  trackFieldBlur(fieldId: string): void {
    const startTime = this.fieldTimers.get(fieldId);
    const duration = startTime ? Date.now() - startTime : 0;
    this.fieldTimers.delete(fieldId);
    this.addEvent('field_blur', { field_id: fieldId, duration_ms: duration });
  }

  trackPageView(pageNumber: number): void {
    this.addEvent('page_view', { page_number: pageNumber });
  }

  trackSubmit(): void {
    const totalDuration = Date.now() - this.startTime;
    this.addEvent('submit', { duration_ms: totalDuration });
    this.flush(true);
  }

  trackAbandon(): void {
    this.addEvent('abandon', { duration_ms: Date.now() - this.startTime });
    this.flush(true);
  }

  private addEvent(eventType: string, extra: Record<string, unknown> = {}): void {
    this.events.push({
      event_type: eventType,
      session_id: this.sessionId,
      ...extra,
    });
  }

  private flush(useBeacon = false): void {
    if (this.events.length === 0 || this.flushing) return;
    this.flushing = true;

    const payload = JSON.stringify({
      form_id: this.formId,
      session_id: this.sessionId,
      events: [...this.events],
    });
    this.events = [];

    if (useBeacon && navigator.sendBeacon) {
      navigator.sendBeacon(
        `${this.restUrl}analytics/track`,
        new Blob([payload], { type: 'application/json' }),
      );
    } else {
      fetch(`${this.restUrl}analytics/track`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: payload,
        keepalive: true,
      }).catch(() => {});
    }

    this.flushing = false;
  }
}
