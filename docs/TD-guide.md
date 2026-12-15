# Race-day draw procedure for the Technical Delegate

This procedure tells a Technical Delegate (TD) how to run the start-order draw on race day with the FIS draw system, and what to do if the system is not available. No technical knowledge is needed.

**The one rule:** if the online draw system is not working 15 minutes before the draw, switch to the backup laptop. Do not wait for a fix. If only the public random number is missing, stay online and draw with dice on the same page.

## Why the draw works this way

Draws are public and sometimes disputed, so FIS must be able to show that nobody, including FIS, could influence the result. Each step of the ceremony exists for one of these reasons:

- **The start list is fixed before the randomness exists.** Online, it is sent when you press START, before the random number is published. With dice, the list is locked and its fingerprint read out before anyone rolls. The fingerprint (below) is printed with the result, so nobody can change the list afterwards.
- **The randomness comes from outside, never from FIS.** Online, it is the next public random number from drand, a service run by independent organisations. It is published a few seconds after you press START, so nobody, including FIS, can know it in advance. When drand cannot be reached, and on the backup laptop, it is an ordinary six-sided die rolled 15 times in front of the jury.
- **There is only one press.** The draw cannot be repeated because someone dislikes the result. A redraw is only possible for a factual error, such as a wrong start list, or after a postponement of a day or more, and both draws stay on record.
- **Everything is printed, signed and can be checked.** Anyone with the draw page can press Verify and their own browser recomputes the order from the published values.

**What the start list hash is.** It is a fingerprint of the start list: 64 characters computed from every athlete's FIS code, name, nation, birth year and points. The same list always gives the same fingerprint, and changing anything, even one point, gives a completely different one. The order in which the athletes were typed does not matter. The rule set hash does the same for the groups and rules. On the backup laptop you read out the first 16 characters before the dice are rolled, so anyone can compare them with the printout afterwards.

**What decides the order.** Only five things: a fixed label, the start list hash, the rule set hash, the random value (drand or dice) and its round number (0 for dice). The time of the press is recorded but never used.

## The process in brief

1. **Prepare the day before.** Check the start list and the group rules, and make sure the backup laptop and kit are ready.
2. **Test in the morning.** Run a practice draw from the venue about an hour before. It is marked TEST, is never public and never counts.
3. **Enter the official draw.** On the New draw page, enter the competition, the rule set and the start list, and check them, with the page on the big screen.
4. **Press START once, in public.** The order appears on your screen a few seconds later. Confirm it, and it becomes official and public.
5. **Sign and publish.** Read out the order, print it, sign it with a witness and post it.

If the public random number cannot be reached, the online system offers a dice draw on the same page instead. If the online system itself is not working, the backup laptop runs the same steps without internet, also with dice. If the laptop fails too, numbered tokens are drawn from a bag. A backup or bag draw is entered into the online system after the race.

**About the times in this document:** T is the scheduled draw time. All times are in minutes: T−60 min means 60 minutes before. Steps after the draw are timed from the press.

## Timeline and kit

| When | What |
| --- | --- |
| Day before, by 18:00 | Check start list and rules, prepare backup laptop and kit |
| T−60 min | Practice draw from the venue |
| T−45 min | Room set up |
| T−30 min | Enter the official draw: competition, rule set, start list |
| T−15 min | Decide: online or backup |
| T | Press START once |
| Press +5 min | Order confirmed, read out, printed and signed |
| Press +30 min | Start list published |

**Kit:**

- Backup laptop with the backup draw app installed, charger and power bank
- USB stick with a second copy of the backup app and the start list file
- Printer and paper, or a second way to print (race office)
- 5 ordinary six-sided dice and 2 spares, in a clear cup (used online too, if the public random number is unavailable)
- 5 blank paper draw forms
- Bag draw kit: an opaque bag and numbered tokens up to the largest group size
- Phone with the draw system support number saved
- Printed start list

## Day before

Finish everything that does not depend on the morning, so race morning is only checks and the ceremony.

1. **Sign in** to the draw system and make sure your login works on race day. A login lasts 12 hours, so sign in again on race morning. If it does not work, ask support for race-day access now.
2. **Check the start list:** every athlete's FIS code, name, nation and birth year, and the points used for seeding. The same FIS code twice is refused; the same name, birth year and nation under two codes is flagged for you to check.
3. **Check the draw rules** for the competition: which ranks form each group (for example 1–7, 8–15, the rest), whether the last group is drawn or ordered by points, and what happens when two athletes tie on the boundary of a group. Ties are where disputes start, so settle this now.
4. **Save the start list** as a spreadsheet (FIS code, name, nation, birth year, points) onto the backup laptop and the USB stick, and print one copy. Both apps take it pasted from the spreadsheet.
5. **Put the backup app on the laptop:** download it from the online system (Import offline draw page, "Download the offline backup"). It is one HTML file that opens from disk.
6. **Practise on the backup laptop** with the internet turned off: paste the start list and run one test draw. Check the app version shown on the draw page is the current approved version.
7. **Book the room and the big screen**, and invite representatives of all participating nations, as FIS rules require. Tell them the draw time and that two of them may be asked to roll dice if dice are used.
8. **Check the kit** against the list above.

## Race morning (T−60 min to T−30 min)

A practice draw from the venue proves that everything you will need works: the venue internet, your login and the draw system.

1. **T−60 min: run a practice draw.** In the draw system, open **New draw**, set **Draw type** to **Test**, load the start list and press START. Test draws are marked TEST, are never published and can never become the official draw. Run as many as you like.
2. Check the practice result shows a start order, then press **Verify** on the draw page and check it says verified. If anything fails, try once more, then call support and get the backup laptop ready now, not at the last minute.
3. **T−45 min: set up the room.** Big screen showing the New draw page, backup laptop open beside you, printer on, dice and paper forms on the table.
4. **T−30 min: enter the official draw.** On **New draw**, enter the competition name and FIS codex, set **Draw type** to **Official**, choose the rule set and paste the start list. Check the number of athletes and the groups shown under the rule set. Fix any warning now: after the press the list cannot change.

## Online draw (T−15 min to the press)

This is the normal way. You press START once. The system waits for the next public random number from drand, a few seconds, and computes the order from it, the start list and the rules.

1. **T−15 min: decide.** Go ahead online only if the practice draw worked and the official draw is entered and checked. If not, switch to the backup laptop now.
2. **T: press START once.** Tell the room: "Pressing START makes the draw. It cannot be repeated." The clock on the screen stops at the moment of the press; that time is a record only and does not affect the order. Your screen shows the start order a few seconds later. The public sees it only after you confirm (next steps).
3. **Do not press again.** If the screen freezes, wait 30 seconds and reload the page. If the answer never arrived, the New draw page shows **Unfinished request** with a **Resend** button: resending returns the stored draw, never a second one. Nothing is silently lost: either the draw is saved or the failure is recorded.
4. **Right after the press: confirm, then read out the order** group by group from the big screen. Press **I have this start order on my screen: confirm** first: the draw is already saved, and confirming makes it official and public. If the connection is lost before you can confirm, use the backup laptop; see Problems and disputes.
5. **Within 5 min of the press: print and sign.** Print the draw page. It shows the order and the evidence (the codes anyone can check). You and one witness sign it.

## If the public random number is not available: dice online

If drand cannot be reached, nothing is drawn and the New draw page shows **Draw with dice instead**. You stay online, with the same start list and rules, and dice rolled in front of the jury replace the public random number. You have 15 minutes and one try.

1. **Announce it:** "The public random number is not available, so we draw with dice. Everything else stays the same."
2. **Roll an ordinary six-sided die 15 times** in front of the jury. Rolling several dice at once is fine: read them left to right. Read each roll aloud.
3. **Type the 15 rolls twice** (both entries must match; spaces are ignored), a **reason** of at least 10 characters, and the **witnesses**, one name per line.
4. **Press Draw with these dice.** The draw page is labelled "Witnessed dice" and shows the dice, the witnesses and the reason. Confirm, read out, print and sign as for a normal online draw.

Only the official whose draw failed can enter the dice, only for that same start list and rules, and only once. If the 15 minutes pass, nothing was drawn: press START again or switch to the backup laptop.

## When to switch

```mermaid
flowchart TD
    A["T−15 min: is the online draw system working,<br/>and the official draw entered and checked?"] -->|Yes| B["Online draw: press START once"]
    A -->|No| L["Backup laptop draw with dice"]
    B --> R{"Public random number available?"}
    R -->|Yes| OK["Confirm, read out, print and sign"]
    R -->|No| D["Dice online, same page, within 15 min"]
    D --> OK
    B -->|"System fails after the press"| L
    L -->|"Laptop fails too"| G["Bag draw with numbered tokens"]
```

Decide at T−15 min at the latest, or the moment an online draw fails after the press. Switching early is never wrong; switching late delays the race. If only the public random number is missing, you do not need to switch: draw with dice online (above).

## Backup laptop draw

The backup laptop runs the same draw without internet. It looks and works like the online New draw page, with one extra **Dice** card: dice rolled in front of the jury replace the public random number, so the result is still not in anyone's hands. It keeps everything in the browser as you type. Switching at T−15 min keeps the schedule; if you switch later, announce the new draw time.

1. **Announce the switch:** "The online system is not available, so we use the backup draw. It follows the same rules." Note the reason on the draw form.
2. **Enter the draw** as online: competition name and FIS codex, **Draw type** Official, the rule set, and the start list pasted from the spreadsheet saved the day before. Check the number of athletes matches the printed list.
3. **Lock the start list** in the Dice card. The list and rules cannot change after this.
4. **Read out the fingerprint.** The screen shows the first 16 characters of the start list hash, in two groups of 8. Read them aloud and write them on the board before anyone rolls. A witness may photograph the screen.
5. **Roll the dice.** Two team captains (or two other witnesses) roll an ordinary six-sided die 15 times in view of the room; several dice at once is fine, read left to right. Read each roll aloud. Type the rolls twice, ideally by two people, and press **Record the dice**.
6. **Press START once.** The order appears. A second press is refused. The time shown is the laptop clock, recorded only; it does not affect the order.
7. **Read out the order** group by group.
8. **Save the draw file:** press **Save the draw file (.fisdraw.json)** and copy it to the USB stick. Do not open or change it; it is imported into the online system later.
9. **Print and sign.** Print after saving, so the printout and the file match. The printout lists the order, the dice, the codes and the laptop time, with a QR code. You and one witness sign it.

If the printer fails, show the order on screen, photograph it together with the dice, copy the order onto a paper draw form by hand and sign that. Print later from the laptop.

## Bag draw (last resort)

Use the bag only when neither the online system nor the backup laptop can be used. It is fair, but afterwards only the witnesses can confirm how it went, so their signatures matter.

1. Announce the switch and the reason.
2. For each group to be drawn, show the room tokens numbered 1 to the group size, then put them in the bag.
3. Call the athletes of the group in FIS-code order, lowest first. For each one, a witness draws a token without looking; its number is the athlete's position in the group. Read it aloud.
4. Write each result on the paper draw form as it is drawn, not afterwards.
5. Groups ordered by points, not drawn, are filled in from the start list.
6. You and two witnesses sign the form, with the race-clock times when the draw started and finished.
7. Photograph the form. It is entered into the online system after the race.

## Problems and disputes

Never redraw because someone dislikes the result. A redraw is allowed only for a factual error, such as a wrong start list, or when the race is postponed by a day or more, which FIS rules require. It needs approval from FIS draw system support and a written reason, and both draws stay on record.

| Situation | What to do |
| --- | --- |
| Practice draw fails at T−60 min | Try once more, call support, get the backup laptop ready |
| System stops working before T−15 min | Switch to the backup laptop |
| Error on screen after the press | Do not press again. Reload after 30 seconds and use Resend if offered. If the order is shown, continue. If not, switch to the backup laptop and announce a new draw time. If the connection is lost before you confirmed, run the backup laptop draw: once imported, it becomes the official draw, and the unconfirmed online draw is set aside with the reason "connection lost before confirmation". Both stay on record and are visible, and support is told |
| System says the public random number is not available | Draw with dice online on the same page, within 15 minutes. If that fails too, switch to the backup laptop |
| Athlete missing or wrongly listed, found before the press | Correct the list, then press START |
| Same, found after the draw | Call support to request a redraw with the reason. An admin makes it; it replaces the first draw, and both are published |
| Two athletes tie on a group boundary | Apply the tie rule checked the day before. If the rule set refuses ties, the system refuses the draw before anything is drawn: resolve the tie first |
| Dice typed wrongly, noticed after the press | The draw stands as printed; note it on the form |
| A team disputes the draw | Give them the draw page: Verify recomputes the order in their own browser. Note the dispute and the outcome on the form |
| Backup laptop fails during the draw | Switch to the bag draw; note the time and reason |

Every problem is recorded. Online problems, including every failed draw attempt, are recorded by the system automatically. Anything on the backup laptop or with the bag, you note on the form and send to support with the draw.

## After the draw

1. **Within 30 min of the press: publish.** Post the signed printout on the official notice board, and share the draw link with the teams and the timing provider.
2. **Give the order to timing.** After an online draw, the timing provider can take it directly from the system. After a backup or bag draw, give them the printed order.
3. **Within 24 hours, import a backup laptop draw:** in the online system choose **Import offline draw**, add the saved draw file and, if you have it, a scan of the signed printout. The system recomputes the whole draw from the file and refuses it on any difference; if it does, do not try to fix the file, contact support. If an online draw was made but never confirmed, the system sets it aside at this point with the reason "connection lost before confirmation", and tells support; you do not need to do anything.
4. **Within 24 hours, send a bag draw to support:** the order, one line on how it was drawn, and the photo of the signed form. Support enters it as a manual draw, marked as not verifiable.
5. **Report any problem** on the backup laptop or with the bag to support: when, what happened and what you did.
6. **Keep the paper** with the rest of the race paperwork.

## Checklist

**Day before**

- [ ] Login works for race day
- [ ] Start list and points checked
- [ ] Group rules and tie rule checked
- [ ] Start list saved to laptop and USB, one copy printed
- [ ] Test draw on the backup laptop with internet off, app version checked
- [ ] Kit complete: laptop with the backup app, charger, power bank, USB, printer, 7 six-sided dice, paper forms, bag kit

**Race morning**

- [ ] T−60 min: practice draw worked and verified
- [ ] T−45 min: room, big screen, laptop, printer ready
- [ ] T−30 min: official draw entered and checked
- [ ] T−15 min: online or backup decided
- [ ] T: START pressed once, and confirmed on screen
- [ ] Within 5 min of the press: order read out, printed, signed by TD and witness

**Backup laptop only (and online dice: 15 rolls typed twice, reason and witnesses entered)**

- [ ] Start list locked, fingerprint read out and written on the board before the dice
- [ ] Dice rolled in public (15 rolls) and typed in twice
- [ ] Draw file saved to laptop and USB, then printed and signed

**After**

- [ ] Signed printout on the notice board
- [ ] Order given to timing
- [ ] Backup draw imported, or bag draw sent to support, within 24 hours
- [ ] Problems recorded
