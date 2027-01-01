import { Controller } from "@hotwired/stimulus";

const { lang } = document.documentElement;
const nearDay = new Intl.RelativeTimeFormat(lang, { numeric: "auto" });
const otherDay = new Intl.DateTimeFormat(lang, { weekday: "short", month: "short", day: "numeric" });
const hour = new Intl.DateTimeFormat(lang, { hour: "2-digit", minute: "2-digit", hourCycle: "h23" });
const BREAK = 15 * 60_000;

// "today", "yesterday", or a date
const dayOf = (date) => {
  const midnight = (day) => new Date(day).setHours(0, 0, 0, 0);
  // Rounded: a day lasts 23 or 25 hours when the clocks change
  const days = Math.round((midnight(date) - midnight(Date.now())) / 86_400_000);

  // Never "tomorrow", even if the clock of the reader is slow
  return days < -1 ? otherDay.format(date) : nearDay.format(Math.min(days, 0), "day");
};

const onPhone = () => matchMedia("(pointer: coarse)").matches;

/* stimulusFetch: 'lazy' */
export default class extends Controller {
  static targets = ["messages", "time", "divider", "unread", "text", "edit"];
  static values = { onlineUrl: String, typingUrl: String };

  connect() {
    this.groupByTime();
    this.online();
    this.timer = setInterval(() => this.online(), 30_000);

    // Starts with the first message that you missed
    if (this.hasDividerTarget) {
      const top = (element) => element.getBoundingClientRect().top;
      this.messagesTarget.scrollBy(0, top(this.dividerTarget) - top(this.messagesTarget));
    }

    // After a click on a contact, you can write at once. On a phone, the keyboard would hide the messages.
    if (this.element.closest("turbo-frame[src]") && !onPhone()) {
      this.textTarget.focus({ preventScroll: true });
    }
  }

  disconnect() {
    clearInterval(this.timer);
  }

  // For the messages that arrive later: connect() takes care of the first ones
  timeTargetConnected() {
    if (this.timer) this.groupByTime();
  }

  // Shows the time on a new day, or after a break of 15 minutes.
  // The server cannot do it: it does not know your time zone.
  groupByTime() {
    let day, previous;
    for (const target of this.timeTargets) {
      const time = target.querySelector("time");
      const date = new Date(time.dateTime);
      target.hidden = dayOf(date) === day && date - previous < BREAK;
      day = dayOf(date);
      previous = date;
      time.textContent = `${day}, ${hour.format(date)}`;
    }
  }

  // Tells your contacts that you are here
  online() {
    navigator.sendBeacon(this.onlineUrlValue);
  }

  unreadTargetConnected() {
    this.read();
  }

  // Tells the server what you have read, but only if you can see it
  read() {
    const last = this.unreadTargets.at(-1);
    if (document.hidden || !last || last === this.lastRead) return;

    this.lastRead = last;
    navigator.sendBeacon(last.dataset.readUrl);
  }

  // Tells the other person that you are typing, at most once every 2 seconds
  type() {
    if (Date.now() - this.typedAt < 2000) return;

    this.typedAt = Date.now();
    navigator.sendBeacon(this.typingUrlValue);
  }

  // Enter sends, Shift+Enter starts a new line.
  // A phone has no Shift+Enter: there, Enter starts a new line.
  enter(event) {
    if (onPhone()) return;

    event.preventDefault();
    // On a Japanese or Chinese keyboard, this Enter confirms a word
    if (event.isComposing || event.keyCode === 229) return;

    // requestSubmit() would cancel a message that is still leaving
    event.target.form.querySelector("[type=submit]").click();
  }

  // Makes room for the next message while this one leaves
  send() {
    this.sentText = this.textTarget.value;
    this.textTarget.value = "";
    this.textTarget.focus();
    this.typedAt = 0;
    // The list is upside down: 0 is the bottom
    this.messagesTarget.scrollTop = 0;
  }

  // Gives the text back if the message could not leave
  sent({ detail: { success } }) {
    if (success) return;

    this.textTarget.value = `${this.sentText}\n${this.textTarget.value}`.trim();
  }

  cancel({ target }) {
    target.form.querySelector("a").click();
  }

  editTargetConnected(field) {
    field.setSelectionRange(field.value.length, field.value.length);
  }

  // After an edit, the cursor goes back to the next message
  editTargetDisconnected() {
    this.textTarget.focus({ preventScroll: true });
  }

  // A message that arrives while you open another conversation waits for it.
  // Your own message comes twice, from the form and from Mercure: the page ignores the second one.
  receive({ detail }) {
    const { render } = detail;
    const frame = this.element.closest("turbo-frame");
    detail.render = async (stream) => {
      await frame.loaded;
      if (stream.action === "append") {
        const { id } = stream.templateContent.querySelector("[id^=message-]");
        if (document.getElementById(id)) return;
      }

      return render(stream);
    };
  }
}
