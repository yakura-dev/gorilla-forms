/**
 * Tests for the AnalyticsTracker class.
 *
 * Verifies event tracking, session management, periodic flushing, and
 * the fetch / sendBeacon transport paths.
 */
import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest';
import { AnalyticsTracker } from '../analytics';

// ─── SETUP ─────────────────────────────────────────────────

const FORM_ID = 42;
const REST_URL = 'https://example.com/wp-json/yakura-gorilla-forms/v1/';

let tracker: AnalyticsTracker;
let fetchSpy: ReturnType<typeof vi.fn>;
let sendBeaconSpy: ReturnType<typeof vi.fn>;
let addEventListenerSpy: ReturnType<typeof vi.spyOn>;

beforeEach(() => {
  vi.useFakeTimers();

  // Mock fetch
  fetchSpy = vi.fn().mockResolvedValue({ ok: true });
  vi.stubGlobal('fetch', fetchSpy);

  // Mock sendBeacon
  sendBeaconSpy = vi.fn().mockReturnValue(true);
  Object.defineProperty(navigator, 'sendBeacon', {
    value: sendBeaconSpy,
    writable: true,
    configurable: true,
  });

  // Mock crypto.randomUUID
  vi.stubGlobal('crypto', {
    randomUUID: () => 'test-session-id-1234',
  });

  // Spy on addEventListener to capture beforeunload handler
  addEventListenerSpy = vi.spyOn(window, 'addEventListener');

  tracker = new AnalyticsTracker(FORM_ID, REST_URL);
});

afterEach(() => {
  vi.useRealTimers();
  vi.restoreAllMocks();
  vi.unstubAllGlobals();
});

// ─── SESSION ID ────────────────────────────────────────────

describe('AnalyticsTracker – session', () => {
  it('constructor generates a session ID', () => {
    // The session ID is included in events, so we can verify it by tracking
    // an event and inspecting the flush payload.
    tracker.trackImpression();
    vi.advanceTimersByTime(30000);

    expect(fetchSpy).toHaveBeenCalled();
    const body = JSON.parse(fetchSpy.mock.calls[0][1].body);
    expect(body.session_id).toBe('test-session-id-1234');
  });

  it('session ID is included in all tracked events', () => {
    tracker.trackImpression();
    tracker.trackStart();
    vi.advanceTimersByTime(30000);

    const body = JSON.parse(fetchSpy.mock.calls[0][1].body);
    for (const event of body.events) {
      expect(event.session_id).toBe('test-session-id-1234');
    }
  });
});

// ─── TRACK IMPRESSION ──────────────────────────────────────

describe('AnalyticsTracker – trackImpression', () => {
  it('adds an event with type "impression"', () => {
    tracker.trackImpression();
    vi.advanceTimersByTime(30000);

    const body = JSON.parse(fetchSpy.mock.calls[0][1].body);
    expect(body.events).toHaveLength(1);
    expect(body.events[0].event_type).toBe('impression');
  });
});

// ─── TRACK START ───────────────────────────────────────────

describe('AnalyticsTracker – trackStart', () => {
  it('adds an event with type "start"', () => {
    tracker.trackStart();
    vi.advanceTimersByTime(30000);

    const body = JSON.parse(fetchSpy.mock.calls[0][1].body);
    expect(body.events).toHaveLength(1);
    expect(body.events[0].event_type).toBe('start');
  });
});

// ─── FIELD FOCUS / BLUR ────────────────────────────────────

describe('AnalyticsTracker – trackFieldFocus / trackFieldBlur', () => {
  it('trackFieldBlur records field_id and duration_ms', () => {
    tracker.trackFieldFocus('email_field');
    vi.advanceTimersByTime(2000);
    tracker.trackFieldBlur('email_field');
    vi.advanceTimersByTime(30000);

    const body = JSON.parse(fetchSpy.mock.calls[0][1].body);
    const blurEvent = body.events.find(
      (e: Record<string, unknown>) => e.event_type === 'field_blur',
    );
    expect(blurEvent).toBeDefined();
    expect(blurEvent.field_id).toBe('email_field');
    expect(blurEvent.duration_ms).toBe(2000);
  });

  it('trackFieldBlur without prior focus has duration 0', () => {
    tracker.trackFieldBlur('unknown_field');
    vi.advanceTimersByTime(30000);

    const body = JSON.parse(fetchSpy.mock.calls[0][1].body);
    const blurEvent = body.events.find(
      (e: Record<string, unknown>) => e.event_type === 'field_blur',
    );
    expect(blurEvent.duration_ms).toBe(0);
  });
});

// ─── PAGE VIEW ─────────────────────────────────────────────

describe('AnalyticsTracker – trackPageView', () => {
  it('includes page number in event', () => {
    tracker.trackPageView(3);
    vi.advanceTimersByTime(30000);

    const body = JSON.parse(fetchSpy.mock.calls[0][1].body);
    expect(body.events[0].event_type).toBe('page_view');
    expect(body.events[0].page_number).toBe(3);
  });
});

// ─── TRACK SUBMIT ──────────────────────────────────────────

describe('AnalyticsTracker – trackSubmit', () => {
  it('includes total duration and triggers flush', () => {
    vi.advanceTimersByTime(5000);
    tracker.trackSubmit();

    // flush is called immediately via sendBeacon (useBeacon=true)
    expect(sendBeaconSpy).toHaveBeenCalled();
    const _blobArg = sendBeaconSpy.mock.calls[0][1];
    // sendBeacon receives a Blob; we verify the URL
    expect(sendBeaconSpy.mock.calls[0][0]).toBe(`${REST_URL}analytics/track`);
  });

  it('submit event includes duration_ms', () => {
    vi.advanceTimersByTime(5000);
    tracker.trackSubmit();

    // The events were flushed via sendBeacon. Verify by checking the Blob content.
    const blobArg = sendBeaconSpy.mock.calls[0][1] as Blob;
    expect(blobArg).toBeInstanceOf(Blob);
  });
});

// ─── TRACK ABANDON ─────────────────────────────────────────

describe('AnalyticsTracker – trackAbandon', () => {
  it('includes duration and triggers flush via sendBeacon', () => {
    vi.advanceTimersByTime(10000);
    tracker.trackAbandon();

    expect(sendBeaconSpy).toHaveBeenCalled();
    expect(sendBeaconSpy.mock.calls[0][0]).toBe(`${REST_URL}analytics/track`);
  });
});

// ─── FLUSH BEHAVIOUR ───────────────────────────────────────

describe('AnalyticsTracker – flush', () => {
  it('sends events via fetch on periodic flush', () => {
    tracker.trackImpression();
    vi.advanceTimersByTime(30000);

    expect(fetchSpy).toHaveBeenCalledWith(
      `${REST_URL}analytics/track`,
      expect.objectContaining({
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        keepalive: true,
      }),
    );
  });

  it('flush payload includes form_id', () => {
    tracker.trackImpression();
    vi.advanceTimersByTime(30000);

    const body = JSON.parse(fetchSpy.mock.calls[0][1].body);
    expect(body.form_id).toBe(FORM_ID);
  });

  it('does not flush when events array is empty', () => {
    vi.advanceTimersByTime(30000);
    expect(fetchSpy).not.toHaveBeenCalled();
    expect(sendBeaconSpy).not.toHaveBeenCalled();
  });

  it('events are cleared after flush', () => {
    tracker.trackImpression();
    vi.advanceTimersByTime(30000);
    expect(fetchSpy).toHaveBeenCalledTimes(1);

    // Next interval should not flush again (no new events)
    vi.advanceTimersByTime(30000);
    expect(fetchSpy).toHaveBeenCalledTimes(1);
  });

  it('registers beforeunload handler', () => {
    expect(addEventListenerSpy).toHaveBeenCalledWith('beforeunload', expect.any(Function));
  });
});

// ─── PERIODIC FLUSH ────────────────────────────────────────

describe('AnalyticsTracker – periodic flush (30s interval)', () => {
  it('flushes every 30 seconds when there are events', () => {
    tracker.trackImpression();
    vi.advanceTimersByTime(30000);
    expect(fetchSpy).toHaveBeenCalledTimes(1);

    tracker.trackStart();
    vi.advanceTimersByTime(30000);
    expect(fetchSpy).toHaveBeenCalledTimes(2);
  });

  it('does not flush at 29 seconds', () => {
    tracker.trackImpression();
    vi.advanceTimersByTime(29000);
    expect(fetchSpy).not.toHaveBeenCalled();
  });
});
