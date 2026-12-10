# Rights Manager – documentation

**English** | [Polski](README.pl.md)

Documentation for plugin version **1.04** (ResourceSpace 11).
*(since X.YY)* marks the plugin version in which a feature first appeared. Features without
a mark have been available since 1.00. Change history: [CHANGELOG.md](CHANGELOG.md).

The plugin manages **image consents and licences in bulk**: for a whole featured collection with its
sub-collections, for every resource in which a person was recognised, or for everyone in a
collection. The same person can have different consents in different collections. It shows for every resource whether its rights are complete, can warn or block when a
resource is downloaded or shared, and can write the rights into the names of downloaded files.

**Where:** System > Plugins > Rights Manager > **Options**. Only administrators (permission `a`) can
open this page.

> The status is a working aid, not legal advice. Face vectors used to identify people are
> biometric data (GDPR, article 9): clarify the legal basis with your data protection officer before
> you use face recognition.

---

## Requirements

Rights Manager works with three plugins that are part of ResourceSpace:

| Plugin | Needed for |
|---|---|
| Consent Manager (`consentmanager`) | consents: person, document, use, end date |
| License Manager (`licensemanager`) | licences |
| Faces (`faces`) | the pages **People** and **Faces** and the check of faces; optional |

Consents, licences and their links to resources stay in the tables of these plugins, so their own
pages and notifications keep working. While Consent Manager or License Manager is not active, its
records count as missing.

## Rules

An assignment is a **rule**, not a single action. It also applies to resources added later.

| Rule | Covers |
|---|---|
| Licence → featured collection | all resources in the collection and below it |
| Consent for everyone → featured collection | every person in these resources, for example the participants of an event who all signed |
| Consent → person | all resources in which the Faces plugin named this person |
| Consent → person in a featured collection *(since 1.04)* | only the resources with this person in the collection and below it |

- **Collections:** the collections are shown as a tree, closed at first *(since 1.01; 1.00 showed the whole
  list)*. Click a name to open it, or use **open all** / **close all** (until 1.02 **Expand all** /
  **Collapse all**). Click **Assign**, choose an existing record or enter a new one (name, end date,
  use, document). Before you save you see how many resources are affected, how many already have the
  record and how many faces a consent for everyone would cover.
- **Search in the tree** *(since 1.03 like the tree of Collection Access Manager)*: by name or number. Only the
  matches and the folders above them are shown, also from closed branches; click a match to see what is below
  it. Esc clears the search. **Show only** limits the tree to collections that are *not fully covered* or
  *selected*. Header and folder names stay visible while you scroll.
- **Several collections at once** *(since 1.01)*: tick them and click **Assign to selected collections**. All
  get the same licence or consent. A ticked collection includes everything below it, so the rows below are
  ticked and locked. Ticks stay when you close a branch or search; the window lists all selected
  collections before you save. The box in the header selects all collections, or all matches of the search.
- **Tabs in the window** *(since 1.04)*: **Licence**, **Consent for everyone** and, with the Faces plugin,
  **Consent for selected people**. Until 1.03 the first two were options in one form.
- **People:** tick people and click **Assign consent to selected people**, or click **Assign** in a row
  *(since 1.04)*. "New" creates one consent per person, named after the person, with the same end date and
  use. A document can be added when one person is selected.
- **Rules and history:** **Remove** takes away only the links the rule added. Links made by hand stay.
  **Restore** brings a removed rule back. The history shows who changed what.
- A link that a rule added and somebody deleted by hand comes back with the next check: remove the
  rule instead.
- When a collection is deleted, or Faces is switched off, the links of its rules are kept and the rule
  is marked.

### One person, different consents *(since 1.04)*

A person can take part in several sessions and agree to something else each time. Assign a consent to the
person **in a collection**:

| From | How |
|---|---|
| **Collections** | **Assign** > tab **Consent for selected people**: tick the people recognised in the collection. Also for several ticked collections |
| **People**, and the lists on **Faces** | click a name to open the collections of this person, then **Assign here**. Or **Assign** > **Only in these collections** |
| **Faces**, page of a person | tick faces and click **Assign consent for selected faces**: the collections of these pictures are ticked in the window |
| **Faces > Unknown faces** | tick **then assign a consent** when you save the name |

**The closest consent counts.** Example with three consents of Anna:

| Assigned to | Counts for |
|---|---|
| Anna, all resources | every picture of Anna outside *Sessions* |
| Anna in *Sessions* | *Sessions* and below, except *Sessions / Spring* |
| Anna in *Sessions / Spring* | *Sessions / Spring* and below |

- The closest consent **replaces** the others, also when it has expired: the pictures in *Spring* are then
  *Blocked*, even if the consent for all resources is still valid. Links in Consent Manager follow.
- A resource in two separate collections with different consents of the person is covered as long as one of
  them is valid. To avoid this, do not put the same picture into the collections of different sessions.
- A valid **consent for everyone** still covers all people in its collection. **Withdraw** on the page People
  still blocks the person everywhere; to end the consent for one collection only, withdraw this consent under
  **Consents and licences**.
- A consent belongs to the person, not to one picture: it covers all pictures of the person in the collection,
  also later ones. For pictures that need their own consent, use their own collection.
- New consents for a collection get its name as description, unless you enter one. The list of consents in the
  window shows where each one is used.
- Licences apply to resources and are still assigned to collections, not to people.

## Status

| Status | Meaning |
|---|---|
| **Blocked** | a licence or consent has expired and no other valid one covers it, or a consent was withdrawn |
| **Incomplete** | no licence, an unknown face, a person without consent, or a face match that is not confirmed |
| **Not checked** | Faces has not processed the resource (or found no image) |
| **Expiring** | valid now, but a licence or consent ends soon (default: within 30 days, see Settings) |
| **Not required** | marked by hand: no consent required; the licence is valid |
| **Cleared** | the licence is valid and every detected face has a valid consent and a confirmed match |

When several apply, the first one in this table is shown. Good to know:

- **The status alone does not block anything.** Choose what it does on the page **Downloads and sharing**
  *(since 1.02; before, the plugin only reported)*.
- **A face match alone never clears a resource.** ResourceSpace does not store whether a person or the
  software named a face. These resources stay *Incomplete* (face match not confirmed) unless a consent
  for everyone covers the collection, the resource is marked *Not required* or a person confirms the match
  on the page **Faces** *(since 1.02)*.
- **No detected face does not mean nobody is in the picture**, for example somebody seen from behind.
- **Outbound licences** (rights you give to others) do not count. License Manager preselects "outbound"
  for new records – check existing licences if resources show *No licence*.
- **Consents linked by hand** count when they have expired, unless the same person (same name) has a
  valid one. They do not cover a detected face, because ResourceSpace does not store whose face it is.
- The kind of use (print, web …) is shown, but not checked.
- The last day of validity still counts as valid.

**Not required:** on the page **Resources**, tick resources, enter the reason (crowd, public figure …)
and click **No consent required**. This applies to consents only; a missing or expired licence is
still shown.

**Resource page:** the panel **Rights** shows the status to everybody who is signed in. Faces, names and
consents are shown to people who can edit the resource or have the permission `a`, `cm` or `lm`. External
shares do not show the panel.

## Faces *(since 1.02)*

- **Confirm matches:** choose a person, tick the faces and click **Confirm: this is the person**. The
  confirmation belongs to the face in this picture: it stays when Faces processes the same picture again
  and no longer applies when the file is replaced or the face gets another name.
- **Not this person** makes the face unknown and takes the name out of the metadata of the resource, unless
  another face in the picture has it. The Faces plugin may suggest the same name again later.
- **Unknown faces:** click **Find similar** to collect the same person from other pictures. Faces above the
  similarity set in the Faces plugin are ticked. Enter the name (tick **new person** if it does not exist yet)
  and save: the faces are named and confirmed together. This needs the service of the Faces plugin.
- Faces are named and unnamed only in resources you may edit.
- In 1.02 the pictures of the faces were not visible on this page; corrected in 1.03. "No preview" means that the
  file in which Faces found the face is missing, or that you may not see the resource.

- **Lists of people** *(since 1.04)* look like the tree on the page Collections, with **Assign** in every row. The
  faces of a person and unknown faces can be limited to a collection, and each face of a person shows the consent
  that counts there.

### Names and metadata *(since 1.03)*

Open **Faces > Names and metadata** and choose a person, or click a name on the page **People**.

| Action | Effect |
|---|---|
| **Rename in all resources** | changes the name in the metadata field of the Faces plugin, so every resource with this person shows the new name. Faces, confirmed matches, consents and rules stay. Names of existing consents do not change |
| **Write metadata** | writes a value, for example a nickname, into another metadata field of all resources with the person, or only of those with a confirmed match |
| **Save name** for selected faces | gives only these faces another name, for example when two names belong to one person |

- **Add** keeps the existing values and does not add a value twice. A field with only one possible value is
  skipped when it is already filled in. **Replace** deletes the old values, also those of other people in the
  same pictures.
- Text fields, check boxes, drop-down lists, radio buttons and dynamic keywords can be filled in. In fields with a
  list, commas separate several values. Only dynamic keywords can get new options here.
- Resources you may not edit, locked resources and resource types without the field are skipped and counted.
- Keep the page open until it says *Done*. If it was interrupted, start the same action again.
- The value is written once. Resources in which the person is recognised later do not get it by themselves.
- There is no common undo: the log of each resource shows the old value.

## Withdrawing a consent *(since 1.02)*

Click **Withdraw** and, if you like, enter a reason. **Undo withdrawal** restores the previous state.

| Where | Effect |
|---|---|
| **People** | every resource with a face of this person becomes *Blocked*, also where a consent for everyone covers the collection. Consents assigned only to this person end as well |
| **Consents and licences** | this consent ends; its last valid day is the day before. Resources that another valid consent covers are not blocked |

- A withdrawn consent stays ended, even when its date is changed in Consent Manager.
- A person stays withdrawn until you click **Undo withdrawal**, also when you assign a new consent.
- Resources marked *Not required* do not depend on a consent and stay available.
- External shares are not deleted. Set **Block** for downloads to cover them; the CSV report shows how many
  shares a resource has.

## Downloads and sharing *(since 1.02)*

For each of the statuses *Blocked*, *Incomplete*, *Not checked* and *Expiring* choose **Allow**, **Warn** or
**Block**, separately for downloads and sharing. After installation and after the update everything is allowed.

| | Warn | Block |
|---|---|---|
| **Download** | question before the download on the resource page; note in the form for collections | refused by the server, also in external shares and for files made by Format Chooser and Transform. Collections are downloaded without the blocked resources |
| **Sharing** | message when the share page opens | no new or changed links and no e-mails for the resource, or for a collection that contains it |

- The status is calculated at the moment of the download, so a withdrawal works at once.
- **User groups without these limits** can be chosen. This never applies to visitors of an external share.
- Previews in the browser stay visible. The check works in ResourceSpace's download page: somebody who already
  knows the direct address of a file in the filestore is not stopped. `$hide_real_filepath = true;` in
  `config.php` sends all files through this page.
- An archive of a collection that was already prepared as an offline job is not checked again.

## File names *(since 1.02)*

Adds rights information to the names of downloaded files, one by one or in a collection, for example
`RS1234_portrait_until-2027-01-31_Anna-Kowalska_Studio-Nowak.jpg`. Files in ResourceSpace keep their names.
Switched off after installation.

The **pattern** is text with placeholders. A part in `[square brackets]` is left out when its placeholder is
empty, so files without rights information keep their usual name. Default:
`%name[_until-%until][_%people][_%licence]`.

| Placeholder | Meaning |
|---|---|
| `%name` | the name ResourceSpace would use (its own setting for file names); required |
| `%until` | may be used until: the earliest end of licence and consents |
| `%licence_until`, `%consent_until` | end of the licence; end of the consent that ends first |
| `%people` | people in the picture: names from Faces and from consents linked by hand |
| `%licence`, `%licence_id`, `%licence_use` | licence holder, number, use |
| `%consent`, `%consent_id`, `%consent_use` | names and numbers of the consents, use covered by all of them |
| `%status`, `%resource` | rights status, resource ID |

- The page shows the new name of an example resource while you type.
- Other metadata, for example a copyright field: add `%field<ID>` to ResourceSpace's own file name format
  (System > System configuration, download filename format). It becomes part of `%name`.
- With several licences the one that ends last counts; with several people the consent that ends first.
- You choose the date format, full names, first names or initials, how many names appear, and whether accents
  and spaces are replaced. Names longer than 200 bytes are shortened.
- **Names of people are personal data:** everybody who gets the file can read them. They are left out in
  external shares unless you allow it, and for users who may not see the names field or the faces.
- The rights are those at the time of the download. A name cannot change when a consent is withdrawn later.
- Files made by Transform keep the name chosen there.

## Reports and summary *(since 1.02)*

- **CSV** on the pages Resources (with the chosen filters), People, and Consents and licences. **CSV (;)** is
  separated by semicolons, for Excel in most European countries. Reports contain personal data; the history
  shows who created one.
- **Summary** (Settings): every day, week or 30 days one message with blocked, incomplete and expiring
  resources, faces to check, and consents and licences that end. It goes to all system administrators or to the
  users you enter, as a system message or e-mail. It needs the ResourceSpace cron.

## Consents and licences

One list of all records with a search. Tick records and set a new end date for all of them at once.
Contact data and documents are on the record's own page (**Edit**).

**Automatic archiving:** Consent Manager and License Manager can move resources to another workflow
state when a record expires. They move **all** resources linked to the record – with rules this can be
a whole collection. Rights Manager shows a warning while this is switched on.

## Updates

- Changes are carried out in small steps while the options page is open; you can leave the page, the
  ResourceSpace cron (`batch/cron.php`) finishes the work.
- A resource added to or removed from a featured collection is updated at the end of the same request.
- New faces, new names and expired dates are found by the complete check once a day (cron, or when the
  options page is opened) or with **Check all now**.

## Installation and files on the server

### Download and installation

The plugin is distributed as a `rights_manager-<version>.zip` archive on the releases page:
<https://github.com/s29829/rights_manager/releases>. The archive contains the folder `rights_manager/` with the code,
license and documentation. Below, `<RS_ROOT>` is the ResourceSpace installation folder (e.g.
`/var/www/resourcespace`) and `www-data:www-data` is the user and group that run PHP – with Apache on RHEL, Rocky, Alma or
Fedora `apache:apache` (see "nginx or Apache" below).

**In the browser:** Plugin Manager > Upload a plugin > choose the `.zip` file > Upload (when
updating: **Overwrite**).

**From the command line (CLI)** – download, unpack and set the permissions:

```bash
VER=<version>                    # version number from the releases page, e.g. 1.00
cd /tmp
curl -fLO https://github.com/s29829/rights_manager/releases/download/v$VER/rights_manager-$VER.zip
sudo rm -rf <RS_ROOT>/plugins/rights_manager        # only when updating (the plugin data is in the database)
sudo unzip -q rights_manager-$VER.zip -d <RS_ROOT>/plugins/
sudo chown -R www-data:www-data <RS_ROOT>/plugins/rights_manager
sudo find <RS_ROOT>/plugins/rights_manager -type d -exec chmod 755 {} \;
sudo find <RS_ROOT>/plugins/rights_manager -type f -exec chmod 644 {} \;
```

**With git:** the repository <https://github.com/s29829/rights_manager> contains the complete plugin folder:

```bash
sudo git clone https://github.com/s29829/rights_manager <RS_ROOT>/plugins/rights_manager
sudo chown -R www-data:www-data <RS_ROOT>/plugins/rights_manager
```

Update: `sudo git -C <RS_ROOT>/plugins/rights_manager pull`.

### nginx or Apache

The plugin works the same with both web servers. Only the user that runs PHP, the service names
and a few server settings differ – use the user and group from the table in the commands above:

| | nginx + PHP-FPM (Ubuntu / Debian) | Apache (Ubuntu / Debian) | Apache (RHEL, Rocky, Alma, Fedora) |
|---|---|---|---|
| User:group that runs PHP | `www-data:www-data` | `www-data:www-data` | `apache:apache` |
| Reload after an update | `sudo systemctl restart php8.3-fpm` | mod_php: `sudo systemctl reload apache2`; PHP-FPM: `sudo systemctl restart php8.3-fpm` | mod_php: `sudo systemctl reload httpd`; PHP-FPM: `sudo systemctl restart php-fpm` |

- **Who runs PHP:** with Apache and mod_php the Apache user; with PHP-FPM (nginx or Apache) the user
  of the PHP-FPM pool (`user =` / `group =` in `/etc/php/<version>/fpm/pool.d/www.conf`, on the RHEL
  family `/etc/php-fpm.d/www.conf`). Check: `ps -o user= -C php-fpm8.3,php-fpm,apache2,httpd | sort -u`.
- **Permissions:** folders `755`, files `644`, owner = that user and group (commands above). The plugin
  files only need to be readable; `<filestore>` must be writable for that user – exactly as
  ResourceSpace itself requires.
- **SELinux (RHEL family):** after unpacking restore the file labels:
  `sudo restorecon -R <RS_ROOT>/plugins/rights_manager`. The filestore needs the writable label (usually set when
  ResourceSpace was installed): `sudo semanage fcontext -a -t httpd_sys_rw_content_t "<filestore>(/.*)?"`
  and `sudo restorecon -R <filestore>`.

Finally: System > Plugins, activate "Consent Manager", "License Manager" and "Rights Manager", then click
**Options** next to Rights Manager. The first check of all resources starts by itself.

### Files and data

The rules, marks, status and history are in the database tables `rights_manager_rule`,
`rights_manager_link`, `rights_manager_status`, `rights_manager_exempt`, `rights_manager_confirm`,
`rights_manager_withdrawal` and `rights_manager_log`; the settings are in `sysvars`. The plugin creates missing
tables itself when the options page is opened or the cron runs. **After an update open the options page
once:** until then the panel, the limits and the file names are not active; the database user needs the right to create tables, which ResourceSpace requires anyway.
Nothing is stored in the filestore except documents of consents and licences, in the folders of their
own plugins. Include the database in your backups.

## Reset plugin

The **Reset plugin** box in Settings (after typing `RESET`) deletes the rules, marks, confirmed matches,
withdrawals, status, history and settings. **Consents, licences and their links to resources stay**; links added by rules can afterwards
only be removed by hand. To take them away, remove the rules before the reset. This cannot be undone.

## License

- The plugin is licensed under the **PolyForm Noncommercial License 1.0.0** (file
  [LICENSE](LICENSE)).
- It is **free** for private and noncommercial use, and for noncommercial organizations
  (education, public institutions, charities). You may change and share it for these purposes,
  keeping the license text.
- **Commercial use** (a company, services for clients, a paid product) requires the author's
  written permission: <https://github.com/s29829>. Details: [LICENSE-COMMERCIAL.md](LICENSE-COMMERCIAL.md).
