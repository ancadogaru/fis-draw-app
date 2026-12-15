# Race-day draw procedure for the Technical Delegate

As Technical Delegate (TD), use this guide to run the start-order draw on race day with the FIS draw system, and to know what to do if the system is not available. You need no technical knowledge.

**The one rule:** if the online draw system is not working 15 minutes before the draw, switch to the backup laptop. Do not wait for a fix. If only the public random number is missing, stay online and draw with dice on the same page.

## The process in brief

1. **Prepare the day before.** Check the start list and the group rules. Make sure the backup laptop and kit are ready.
2. **Test in the morning.** Run a practice draw from the venue about an hour before. The system marks it TEST: it never goes public and never counts.
3. **Enter the official draw.** Put the New draw page on the big screen. Enter the competition, the rule set and the start list, and check them.
4. **Press START once, in public.** The order appears on your screen a few seconds later. When you confirm it, it becomes official and public.
5. **Sign and publish.** Read out the order, print it, sign it with a witness and post it.

If the system cannot reach the public random number, it offers a dice draw on the same page instead. If the online system itself is not working, the backup laptop runs the same steps without internet, also with dice. If the laptop fails too, witnesses draw numbered tokens from a bag. After the race, every backup or bag draw goes into the online system.


## Timeline and kit

T is the scheduled draw time. All times are in minutes: T−60 min means 60 minutes before the draw. Steps after the draw count from the moment you press START.

| When | What to do |
| --- | --- |
| Day before, by 18:00 | Check the start list and rules. Prepare the backup laptop and kit |
| T−60 min | Run a practice draw from the venue |
| T−45 min | Set up the room |
| T−30 min | Enter the official draw: competition, rule set, start list |
| T−15 min | Decide: online or backup |
| T | Press START once |
| Press +5 min | Confirm, read out, print and sign the order |
| Press +30 min | Publish the start list |

**Kit:**

- Backup laptop with the backup draw app installed, charger and power bank
- USB stick with a second copy of the backup app and the start list file
- Printer and paper, or a second way to print (race office)
- 5 ordinary six-sided dice and 2 spares, in a clear cup (you also need them online if the public random number is not available)
- 5 blank paper draw forms
- Bag draw kit: an opaque bag and numbered tokens up to the largest group size
- Phone with the draw system support number in its contacts
- Printed start list

## Day before

Finish everything that does not depend on the morning, so that race morning holds only checks and the ceremony.

1. **Sign in** to the draw system and make sure your login will work on race day. A login lasts 12 hours, so sign in again on race morning. If it does not work, ask support for race-day access now.
2. **Check the start list:** every athlete's FIS code, name, nation and birth year, and the points for seeding. The system refuses the same FIS code twice. If the same name, birth year and nation appear under two codes, it flags them for you to check.
3. **Check the draw rules** for the competition:
   - which ranks form each group (for example 1–7, 8–15, the rest)
   - whether the last group gets drawn or follows points order
   - what happens when two athletes tie on the boundary of a group

   Ties are where disputes start, so settle this now.
4. **Save the start list** as a spreadsheet (FIS code, name, nation, birth year, points) on the backup laptop and the USB stick, and print one copy. You paste the list from the spreadsheet into both apps.
5. **Install the backup app on the laptop.** Download it from the online system: on the **Import offline draw** page, choose **Download the offline backup**. It is a single HTML file that opens from disk.
6. **Practise on the backup laptop** with the internet off: paste the start list and run one test draw. Check that the draw page shows the current approved app version.

## Race morning (T−60 min to T−30 min)

A practice draw from the venue proves that everything you need works: the venue internet, your login and the draw system.

1. **T−60 min: run a practice draw.** In the draw system, open **New draw**, set **Draw type** to **Test**, load the start list and press START. The system marks test draws TEST, never publishes them and never lets them become the official draw. Run as many as you like.
2. **Check the result.** Make sure the practice result shows a start order. Then press **Verify** on the draw page and check that it says verified. If anything fails, try once more, then call support and get the backup laptop ready now, not at the last minute.
3. **T−45 min: set up the room.** Put the New draw page on the big screen, open the backup laptop beside you, switch on the printer, and lay the dice and paper forms on the table.
4. **T−30 min: enter the official draw.** On **New draw**, enter the competition name and FIS codex, set **Draw type** to **Official**, choose the rule set and paste the start list. Check the number of athletes and the groups under the rule set. Fix any warning now: after the press, nobody can change the list.

## Online draw (T−15 min to the press)

This is the normal way. You press START once. The system waits a few seconds for the next public random number from drand. It then computes the order from that number, the start list and the rules.

1. **T−15 min: decide.** Go ahead online only if the practice draw worked and you have entered and checked the official draw. If not, switch to the backup laptop now.
2. **T: press START once.**
   - The clock on the screen stops at the moment of the press. That time is a record only and does not affect the order.
   - Your screen shows the start order a few seconds later. The public sees it only after you confirm (step 4).
3. **Do not press again.** If the screen freezes, wait 30 seconds and reload the page. If the answer never arrived, the New draw page shows **Unfinished request** with a **Resend** button. Resending returns the stored draw, never a second one. 
4. **Right after the press: confirm.** Press **I have this start order on my screen: confirm** first. The system has already saved the draw; confirming makes it official and public. If you lose the connection before you can confirm, use the backup laptop (see [Problems and disputes](#problems-and-disputes)).
5. **Within 5 min of the press: print and sign.** You and one witness sign it.

## If the public random number is not available: dice online

If the system cannot reach drand, it draws nothing, and the New draw page shows **Draw with dice instead**. You stay online, with the same start list and rules. Dice rolls in front of the jury replace the public random number. You have 15 minutes and one try.

1. **Announce it:** "The public random number is not available, so we draw with dice. Everything else stays the same."
2. **Roll an ordinary six-sided die 15 times** in front of the jury. You can roll several dice at once: read them left to right. Read each roll aloud.
3. **Type the 15 rolls twice.** Both entries must match; the system ignores spaces. Also enter a **reason** of at least 10 characters and the **witnesses**, one name per line.
4. **Press Draw with these dice.** The draw page carries the label "Witnessed dice" and shows the dice, the witnesses and the reason. Confirm, read out, print and sign as for a normal online draw.

Only the official whose draw failed can enter the dice, only for that same start list and rules, and only once. If the 15 minutes pass, the system has drawn nothing: press START again or switch to the backup laptop.

## When to switch

```mermaid
flowchart TD
    A["T−15 min: is the online draw system working,<br/>and have you entered and checked the official draw?"] -->|Yes| B["Online draw: press START once"]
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

The backup laptop runs the same draw without internet. It looks and works like the online New draw page, with one extra **Dice** card: dice rolls in front of the jury replace the public random number, so the result stays out of anyone's hands. The app saves everything in the browser as you type. Switching at T−15 min keeps the schedule. If you switch later, announce the new draw time.

1. **Announce the switch:** "The online system is not available, so we use the backup draw. It follows the same rules." Note the reason on the draw form.
2. **Enter the draw** as you would online: competition name and FIS codex, **Draw type** Official and the rule set. Paste the start list from the spreadsheet you saved the day before. Check that the number of athletes matches the printed list.
3. **Lock the start list** in the Dice card. After this, nobody can change the list or the rules.
4. **Read out the fingerprint.** The screen shows the first 16 characters of the start list hash, in two groups of 8. Read them aloud and write them on the board before anyone rolls. A witness may photograph the screen.
5. **Roll the dice.** Two team captains (or two other witnesses) roll an ordinary six-sided die 15 times in view of the room. They can roll several dice at once: read them left to right. Read each roll aloud. Type the rolls in twice, ideally with a different person typing each time, then press **Record the dice**.
6. **Press START once.** The order appears. The app refuses a second press. The time on screen comes from the laptop clock: the app records it, but it does not affect the order.
7. **Read out the order** group by group.
8. **Save the draw file.** Press **Save the draw file (.fisdraw.json)** and copy the file to the USB stick. Do not open or change it: you import it into the online system later.
9. **Print and sign.** Print after saving, so that the printout and the file match. The printout lists the order, the dice, the codes and the laptop time, with a QR code. You and one witness sign it.

If the printer fails, show the order on screen and photograph it together with the dice. Copy the order by hand onto a paper draw form and sign that. Print from the laptop later.

## Bag draw (last resort)

Use the bag only when you cannot use either the online system or the backup laptop. The bag draw is fair, but afterwards only the witnesses can confirm how it went, so their signatures matter.

1. Announce the switch and the reason.
2. For each group you need to draw, show the room tokens numbered from 1 to the group size, then put them in the bag.
3. Call the athletes of the group in FIS-code order, lowest first. For each athlete, a witness draws a token without looking. Its number is the athlete's position in the group. Read it aloud.
4. Write each result on the paper draw form as the witness draws it, not afterwards.
5. For groups that follow points order instead of a draw, copy the order from the start list.
6. You and two witnesses sign the form. Add the race-clock times when the draw started and finished.
7. Photograph the form. After the race, it goes into the online system (see [After the draw](#after-the-draw)).

## Problems and disputes

Never redraw because someone dislikes the result. A redraw can happen in only two cases:

- a factual error, such as a wrong start list
- a postponement of the race by a day or more, when FIS rules require a redraw

A redraw needs approval from FIS draw system support and a written reason. Both draws stay on record.

| Situation | What to do |
| --- | --- |
| Practice draw fails at T−60 min | Try once more, call support and get the backup laptop ready. |
| System stops working before T−15 min | Switch to the backup laptop. |
| Error on screen after the press | Do not press again. Reload after 30 seconds and use **Resend** if the page offers it. If the order appears, continue. If not, switch to the backup laptop and announce a new draw time. |
| You lose the connection after the press, before you confirm | Run the backup laptop draw. When you import it, it becomes the official draw. The system sets the unconfirmed online draw aside with the reason "connection lost before confirmation". Both draws stay on record and visible, and the system tells support. |
| System says the public random number is not available | Draw with dice online on the same page, within 15 minutes. If that fails too, switch to the backup laptop. |
| You find a missing or wrongly listed athlete before the press | Correct the list, then press START. |
| You find a missing or wrongly listed athlete after the draw | Call support to request a redraw and give the reason. An admin makes the redraw. It replaces the first draw, and the system publishes both. |
| Two athletes tie on a group boundary | Apply the tie rule you checked the day before. If the rule set refuses ties, the system refuses the draw before it draws anything: resolve the tie first. |
| You notice after the press that someone typed the dice wrongly | The draw stands as it is on the printout. Note the error on the form. |
| A team disputes the draw | Give them the draw page: **Verify** recomputes the order in their own browser. Note the dispute and the outcome on the form. |
| Backup laptop fails during the draw | Switch to the bag draw. Note the time and the reason. |

Record every problem. The system records online problems automatically, including every failed draw attempt. For anything that goes wrong on the backup laptop or with the bag, note it on the form and send it to support with the draw.

## After the draw

1. **Within 30 min of the press: publish.** Post the signed printout on the official notice board, and share the draw link with the teams and the timing provider.
2. **Give the order to timing.** After an online draw, the timing provider can take the order directly from the system. After a backup or bag draw, give them the printed order.
3. **Within 24 hours: import a backup laptop draw.** In the online system, choose **Import offline draw**. Add the saved draw file and, if you have it, a scan of the signed printout. The system recomputes the whole draw from the file and refuses it if anything differs. If it refuses the file, do not try to fix it: contact support.
   If you made an online draw but never confirmed it, the system now sets it aside with the reason "connection lost before confirmation" and tells support. You do not need to do anything.
4. **Within 24 hours: send a bag draw to support.** Send the order, one line on how the draw went, and the photo of the signed form. Support enters it as a manual draw and marks it as not verifiable.
5. **Report any problem** on the backup laptop or with the bag to support: when it happened, what happened and what you did.
6. **Keep the paper** with the rest of the race paperwork.

## Checklist

**Day before**

- [ ] Check that your login works for race day
- [ ] Check the start list and points
- [ ] Check the group rules and the tie rule
- [ ] Save the start list to the laptop and USB stick, and print one copy
- [ ] Run a test draw on the backup laptop with the internet off, and check the app version
- [ ] Check the kit: laptop with the backup app, charger, power bank, USB stick, printer, 7 six-sided dice, paper forms, bag kit

**Race morning**

- [ ] T−60 min: run the practice draw and verify it
- [ ] T−45 min: get the room, big screen, laptop and printer ready
- [ ] T−30 min: enter and check the official draw
- [ ] T−15 min: decide online or backup
- [ ] T: press START once, then confirm the order on screen
- [ ] Within 5 min of the press: read out the order, print it, and sign it with a witness

**Dice online only**

- [ ] Roll the dice in public (15 rolls)
- [ ] Type the 15 rolls in twice, and enter the reason and the witnesses

**Backup laptop only**

- [ ] Lock the start list, then read out the fingerprint and write it on the board before anyone rolls
- [ ] Roll the dice in public (15 rolls) and type them in twice
- [ ] Save the draw file to the laptop and USB stick, then print and sign

**After**

- [ ] Post the signed printout on the notice board
- [ ] Give the order to timing
- [ ] Import the backup draw, or send the bag draw to support, within 24 hours
- [ ] Record any problems
